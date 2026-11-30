<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Server;
use App\Entity\Stream;
use App\Entity\User;
use App\Settings\FfmpegSettings;
use App\Streaming\ProcessRunner;
use App\Streaming\ProgressStore;
use App\Streaming\StreamGrantService;
use App\Streaming\StreamReconciler;
use App\Streaming\StreamStateStore;
use App\Streaming\StreamSupervisor;
use App\Streaming\StreamWorker;
use App\Streaming\VodJobStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Engine API: exposes the stream engine state (pid, offline window, back-off
 * counter, ffmpeg progress), manual start/stop actions and the VOD queue.
 *
 * The status model reproduces the observed timeline without copying any
 * original code: up to ~30 s the player still has buffer, between 30–60 s
 * the process dies and offline media is served, recovery restarts ffmpeg in
 * around 60 s, and outages beyond 150 s are flagged as prolonged.
 */
final class EngineController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly StreamReconciler $reconciler,
        private readonly StreamWorker $worker,
        private readonly StreamStateStore $stateStore,
        private readonly ProgressStore $progress,
        private readonly VodJobStore $vodJobs,
        private readonly ProcessRunner $runner,
        private readonly FfmpegSettings $ffmpeg,
        private readonly StreamGrantService $grants,
        private readonly string $streamsDir,
        private readonly string $vodDir,
        private readonly string $progressUrl,
    ) {
    }

    #[Route('/api/v1/engine/overview', name: 'api_engine_overview', methods: ['GET'])]
    public function overview(): JsonResponse
    {
        $user = $this->requireUser();
        if ($user === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $streams = $this->em->getRepository(Stream::class)->findBy(['tenant' => $user->tenant()]);
        $servers = $this->em->getRepository(Server::class)->findBy(['tenant' => $user->tenant()]);
        $mainServer = null;
        foreach ($servers as $server) {
            if ($server->role() === 'main') {
                $mainServer = $server;
                break;
            }
        }

        $items = [];
        $running = 0;
        $offline = 0;
        /** @var array<string, int> $runningByServer */
        $runningByServer = [];

        foreach ($streams as $stream) {
            $item = $this->streamRow($stream);
            $running += $item['state']['running'] ? 1 : 0;
            $offline += $item['state']['status'] === 'offline' ? 1 : 0;

            // XUI One monitoring: per-server status of this stream. An
            // unassigned stream is served by the main node by definition.
            $assigned = $stream->servers()->toArray();
            if ($assigned === [] && $mainServer !== null) {
                $assigned = [$mainServer];
            }
            $item['servers'] = array_map(static function (Server $node): array {
                $healthy = $node->healthy();

                return [
                    'id' => $node->id()->toRfc4122(),
                    'name' => $node->name(),
                    'role' => $node->role(),
                    'healthy' => $healthy,
                    'status' => $healthy ? 'online' : 'offline',
                ];
            }, $assigned);
            if ($item['state']['running']) {
                foreach ($assigned as $node) {
                    $key = $node->id()->toRfc4122();
                    $runningByServer[$key] = ($runningByServer[$key] ?? 0) + 1;
                }
            }
            $items[] = $item;
        }

        $queued = 0;
        $vodActive = null;
        foreach ($this->vodJobs->all() as $job) {
            if ($job['status'] === 'queued') {
                $queued++;
            }
            if ($job['status'] === 'running') {
                $vodActive = ['stream_id' => (int) $job['stream_id'], 'target' => (string) $job['target']];
            }
        }

        $serverRows = array_map(function (Server $node) use ($runningByServer): array {
            $key = $node->id()->toRfc4122();

            return [
                'id' => $key,
                'name' => $node->name(),
                'role' => $node->role(),
                'host' => $node->host(),
                'port' => $node->port(),
                'enabled' => $node->enabled(),
                'healthy' => $node->healthy(),
                'last_seen_at' => $node->lastSeenAt()?->format(\DATE_ATOM),
                'install_status' => $node->installStatus(),
                'install_detail' => $node->installDetail(),
                'stats' => $node->stats(),
                'stats_at' => $node->statsAt()?->format(\DATE_ATOM),
                'streams_assigned' => count($node->streams()),
                'streams_running' => $runningByServer[$key] ?? 0,
            ];
        }, $servers);

        return new JsonResponse([
            'data' => $items,
            'servers' => $serverRows,
            'summary' => [
                'streams' => count($items),
                'running' => $running,
                'offline' => $offline,
                'vod_queued' => $queued,
                'vod_running' => $vodActive !== null ? 1 : 0,
                'vod_active' => $vodActive,
                'backoff_cap_seconds' => StreamSupervisor::RESTART_BACKOFF_CAP_SECONDS,
                'offline_escalation_seconds' => StreamSupervisor::OFFLINE_ESCALATION_SECONDS,
            ],
            'gateway_url' => $this->grants->gatewayUrl(),
        ]);
    }

    #[Route('/api/v1/engine/streams/{id}', name: 'api_engine_stream_status', methods: ['GET'])]
    public function status(string $id): JsonResponse
    {
        [$user, $stream, $error] = $this->stream($id);
        if ($error !== null) {
            return $error;
        }

        return new JsonResponse($this->streamRow($stream));
    }

    #[Route('/api/v1/engine/streams/{id}/start', name: 'api_engine_stream_start', methods: ['POST'])]
    public function start(string $id): JsonResponse
    {
        [$user, $stream, $error] = $this->stream($id);
        if ($error !== null) {
            return $error;
        }
        if (!$stream->enabled()) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Stream is disabled.');
        }

        // Load the persisted pid/offline/back-off state before reconciling;
        // otherwise a manual Start ignores the live state and returns wait.
        $this->restoreWorker($this->numericId($stream));

        $decision = $this->reconciler->tick([
            'binary' => (string) ($this->ffmpeg->get($user->tenant())['binary'] ?? 'ffmpeg'),
            'source' => $stream->sourceUrl(),
            'streamId' => $this->numericId($stream),
            'outputDir' => $this->streamsDir,
            'mode' => $stream->transcodeProfile() !== null ? 'transcode' : 'copy',
            'progressBase' => $this->progressUrl !== '' ? $this->progressUrl : 'http://127.0.0.1',
            // XUI editor fields that shape the fetch/outputs.
            'userAgent' => $stream->userAgent(),
            'headers' => $stream->headers(),
            'cookie' => $stream->cookie(),
            'httpProxy' => $stream->httpProxy(),
            'probesize' => $stream->option('probesize'),
            'customMap' => $stream->customMap(),
            'rtmpPushUrl' => $stream->rtmpPushUrl(),
        ]);

        $this->persistWorkerState($this->numericId($stream));

        return new JsonResponse([
            'stream_id' => $stream->id()->toBase32(),
            'decision' => $decision,
            'state' => $this->stateView($this->numericId($stream)),
        ]);
    }

    #[Route('/api/v1/engine/streams/{id}/stop', name: 'api_engine_stream_stop', methods: ['POST'])]
    public function stop(string $id): JsonResponse
    {
        [$user, $stream, $error] = $this->stream($id);
        if ($error !== null) {
            return $error;
        }

        $this->restoreWorker($this->numericId($stream));
        $this->worker->stop();
        $this->persistWorkerState($this->numericId($stream));

        return new JsonResponse([
            'stream_id' => $stream->id()->toBase32(),
            'decision' => 'stopped',
            'state' => $this->stateView($this->numericId($stream)),
        ]);
    }

    #[Route('/api/v1/engine/streams/{id}/vod/start', name: 'api_engine_vod_start', methods: ['POST'])]
    public function vodStart(string $id): JsonResponse
    {
        [$user, $stream, $error] = $this->stream($id);
        if ($error !== null) {
            return $error;
        }
        if ($stream->kind() !== 'movie') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'VOD start only applies to movie streams.');
        }
        if (!$stream->enabled()) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Stream is disabled.');
        }

        $job = $this->vodJobs->enqueue(
            $this->numericId($stream),
            $stream->sourceUrl(),
            $this->vodDir . '/' . $this->numericId($stream) . '.mp4',
            'movie',
            (string) ($this->ffmpeg->get($user->tenant())['binary'] ?? 'ffmpeg'),
        );

        return new JsonResponse([
            'stream_id' => $stream->id()->toBase32(),
            'job' => $job,
        ], Response::HTTP_CREATED);
    }

    #[Route('/api/v1/engine/streams/{id}/vod', name: 'api_engine_vod_status', methods: ['GET'])]
    public function vodStatus(string $id): JsonResponse
    {
        [$user, $stream, $error] = $this->stream($id);
        if ($error !== null) {
            return $error;
        }

        $job = $this->vodJobs->latestForStream($this->numericId($stream));

        return new JsonResponse([
            'stream_id' => $stream->id()->toBase32(),
            'job' => $job,
        ]);
    }

    private function streamRow(Stream $stream): array
    {
        $numeric = $this->numericId($stream);
        $state = $this->stateView($numeric);

        return [
            'id' => $stream->id()->toBase32(),
            'name' => $stream->name(),
            'kind' => $stream->kind(),
            'enabled' => $stream->enabled(),
            'state' => $state,
            'progress' => $this->progress->read($numeric),
            'vod' => $this->vodJobs->latestForStream($numeric),
        ];
    }

    /**
     * @return array{pid:?int,recoveredAt:?int,offlineSince:?int,restartFailures:int,running:bool,status:string,prolonged:bool,backoff_seconds:int|null}
     */
    private function stateView(int $numericId): array
    {
        $state = $this->stateStore->load($numericId);
        $pid = $state['pid'];
        $running = $pid !== null && $this->runner->isAlive($pid);

        $status = 'idle';
        if ($running) {
            $status = 'running';
        } elseif ($state['offlineSince'] !== null) {
            $status = 'offline';
        } elseif ($state['pid'] !== null) {
            $status = 'stopped';
        }

        $prolonged = $status === 'offline'
            && time() - (int) $state['offlineSince'] >= StreamSupervisor::OFFLINE_ESCALATION_SECONDS;

        return [
            'pid' => $pid,
            'recoveredAt' => $state['recoveredAt'],
            'offlineSince' => $state['offlineSince'],
            'restartFailures' => $state['restartFailures'],
            'running' => $running,
            'status' => $status,
            'prolonged' => $prolonged,
            'backoff_seconds' => $state['restartFailures'] > 0
                ? StreamSupervisor::backoffDelay($state['restartFailures'])
                : null,
        ];
    }

    /**
     * @return array{0: User|null, 1: Stream|null, 2: JsonResponse|null}
     */
    private function stream(string $id): array
    {
        $user = $this->requireUser();
        if ($user === null) {
            return [$user, null, $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.')];
        }

        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return [$user, null, $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.')];
        }

        $stream = $this->em->find(Stream::class, $uuid);
        if (!$stream instanceof Stream || !$stream->tenant()->id()->equals($user->tenant()->id())) {
            return [$user, null, $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.')];
        }

        return [$user, $stream, null];
    }

    private function requireUser(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    private function numericId(Stream $stream): int
    {
        return $stream->xtreamId() !== 0 ? $stream->xtreamId() : crc32($stream->id()->toBinary());
    }

    private function restoreWorker(int $numericId): void
    {
        $state = $this->stateStore->load($numericId);
        $this->worker->restore($state['pid'], $state['recoveredAt'], $state['restartFailures'], $state['offlineSince']);
    }

    private function persistWorkerState(int $numericId): void
    {
        $this->stateStore->save($numericId, $this->worker->state());
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_NOT_FOUND ? 'not_found' : 'error',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
