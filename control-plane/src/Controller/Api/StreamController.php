<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Category;
use App\Entity\EpgChannel;
use App\Entity\Server;
use App\Entity\Stream;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\MapProbeService;
use App\Service\SourceUrlPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StreamController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly SourceUrlPolicy $sources,
        private readonly MapProbeService $mapProbe,
    ) {
    }

    #[Route('/api/v1/streams', name: 'api_streams_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $page = max(1, (int) $request->query->get('page', 1));
        $perPage = min(100, max(1, (int) $request->query->get('per_page', 25)));
        $repository = $this->em->getRepository(Stream::class);
        $criteria = ['tenant' => $tenant];

        $kind = (string) $request->query->get('kind', '');
        if ($kind !== '') {
            $criteria['kind'] = $kind;
        }

        $streams = $repository->findBy($criteria, ['createdAt' => 'DESC'], $perPage, ($page - 1) * $perPage);

        return new JsonResponse([
            'data' => array_map($this->present(...), $streams),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $repository->count($criteria)],
        ]);
    }

    #[Route('/api/v1/streams', name: 'api_streams_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $data = $this->json($request);
        if (!is_array($data) || empty($data['name']) || empty($data['kind']) || empty($data['source_url'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'name, kind and source_url are required.');
        }
        if (!in_array($data['kind'], Stream::KINDS, true)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Unsupported stream kind.');
        }
        if (!Stream::isSupportedSource((string) $data['source_url'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'source_url must be http(s) or s3.');
        }
        try {
            $this->sources->assertAllowed((string) $data['source_url']);
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $stream = new Stream($tenant, (string) $data['name'], (string) $data['kind'], (string) $data['source_url']);
        $stream->setMetadata(
            isset($data['description']) ? (string) $data['description'] : null,
            isset($data['cover_url']) ? (string) $data['cover_url'] : null,
            isset($data['year']) && $data['year'] !== '' ? (int) $data['year'] : null,
            isset($data['duration']) && $data['duration'] !== '' ? (int) $data['duration'] : null,
        );
        if (isset($data['transcode_profile'])) {
            $stream->setTranscodeProfile($data['transcode_profile']);
        }
        try {
            $this->applyPlacement($stream, $data, $tenant);
            if (array_key_exists('timeshift_enabled', $data) || array_key_exists('timeshift_hours', $data)) {
                $stream->setTimeshift((bool) ($data['timeshift_enabled'] ?? false), (int) ($data['timeshift_hours'] ?? 2));
            }
            if (array_key_exists('subtitle_url', $data)) {
                $stream->setSubtitle(
                    $data['subtitle_url'] !== null ? (string) $data['subtitle_url'] : null,
                    (string) ($data['subtitle_language'] ?? 'es')
                );
            }
            if (array_key_exists('server_ids', $data)) {
                $ids = is_array($data['server_ids']) ? $data['server_ids'] : [];
                $stream->assignServers($this->resolveServers($ids, $tenant));
            }
            $this->applyEditor($stream, $data, $tenant);
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }
        $this->em->persist($stream);
        $this->em->flush();

        return new JsonResponse($this->present($stream), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/streams/bulk', name: 'api_streams_bulk', methods: ['POST'])]
    public function bulk(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }
        $data = json_decode($request->getContent(), true);
        $ids = is_array($data) && isset($data['ids']) && is_array($data['ids']) ? array_values($data['ids']) : [];
        $action = is_array($data) ? (string) ($data['action'] ?? '') : '';
        if ($ids === [] || count($ids) > 100 || !in_array($action, ['enable', 'disable'], true)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'ids (1-100) and action enable|disable are required.');
        }

        $updated = 0;
        foreach ($ids as $id) {
            if (!is_string($id)) {
                continue;
            }
            $stream = $this->em->find(Stream::class, \Symfony\Component\Uid\Uuid::fromString($id));
            if (!$stream instanceof Stream || !$stream->tenant()->id()->equals($tenant->id())) {
                continue;
            }
            if ($action === 'enable') {
                $stream->enable();
            } else {
                $stream->disable();
            }
            $updated++;
        }
        $this->em->flush();

        return new JsonResponse(['updated' => $updated, 'action' => $action]);
    }

    #[Route('/api/v1/streams/{id}', name: 'api_streams_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $stream = $this->find($id);

        return $stream === null
            ? $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.')
            : new JsonResponse($this->present($stream));
    }

    #[Route('/api/v1/streams/{id}', name: 'api_streams_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $stream = $this->find($id);
        if ($stream === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.');
        }

        $data = $this->json($request);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        try {
            if (isset($data['name'])) {
                $stream->rename((string) $data['name']);
            }
            if (isset($data['source_url'])) {
                $this->sources->assertAllowed((string) $data['source_url']);
                $stream->changeSource((string) $data['source_url']);
            }
            if (isset($data['enabled'])) {
                $data['enabled'] ? $stream->enable() : $stream->disable();
            }
            if (isset($data['transcode_profile'])) {
                $stream->setTranscodeProfile($data['transcode_profile']);
            }
            $this->applyPlacement($stream, $data, $stream->tenant());
            if (array_key_exists('timeshift_enabled', $data) || array_key_exists('timeshift_hours', $data)) {
                $stream->setTimeshift(
                    (bool) ($data['timeshift_enabled'] ?? $stream->timeshiftEnabled()),
                    (int) ($data['timeshift_hours'] ?? $stream->timeshiftHours())
                );
            }
            if (array_key_exists('subtitle_url', $data)) {
                $stream->setSubtitle(
                    $data['subtitle_url'] !== null ? (string) $data['subtitle_url'] : null,
                    (string) ($data['subtitle_language'] ?? $stream->subtitleLanguage())
                );
            }
            if (array_key_exists('description', $data) || array_key_exists('cover_url', $data)
                || array_key_exists('year', $data) || array_key_exists('duration', $data)) {
                $stream->setMetadata(
                    array_key_exists('description', $data) ? (string) $data['description'] : $stream->description(),
                    array_key_exists('cover_url', $data) ? (string) $data['cover_url'] : $stream->coverUrl(),
                    array_key_exists('year', $data) ? ($data['year'] !== null ? (int) $data['year'] : null) : $stream->year(),
                    array_key_exists('duration', $data) ? ($data['duration'] !== null ? (int) $data['duration'] : null) : $stream->duration(),
                );
            }
            if (array_key_exists('server_ids', $data)) {
                $ids = is_array($data['server_ids']) ? $data['server_ids'] : [];
                $stream->assignServers($this->resolveServers($ids, $stream->tenant()));
            }
            $this->applyEditor($stream, $data, $stream->tenant());
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->flush();

        return new JsonResponse($this->present($stream));
    }

    /**
     * Map probe for the XUI "Map" tab: lists the source's codecs and proposes
     * the default "-map 0:N -map 0:M" selection.
     */
    #[Route('/api/v1/streams/{id}/map/probe', name: 'api_streams_map_probe', methods: ['POST'])]
    public function probeMap(string $id): JsonResponse
    {
        $stream = $this->find($id);
        if ($stream === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.');
        }

        try {
            $result = $this->mapProbe->probe($stream->sourceUrl());
        } catch (\RuntimeException $exception) {
            $status = $exception->getCode() === 1 ? Response::HTTP_SERVICE_UNAVAILABLE : Response::HTTP_UNPROCESSABLE_ENTITY;

            return $this->problem($status, $exception->getMessage());
        }

        return new JsonResponse($result);
    }

    #[Route('/api/v1/streams/{id}', name: 'api_streams_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $stream = $this->find($id);
        if ($stream === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.');
        }

        $this->em->remove($stream);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function find(string $id): ?Stream
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return null;
        }

        try {
            $stream = $this->em->find(Stream::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $stream instanceof Stream && $stream->tenant()->id()->equals($tenant->id()) ? $stream : null;
    }

    private function tenant(): ?Tenant
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->tenant() : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Stream $stream): array
    {
        return [
            'id' => $stream->id()->toRfc4122(),
            'xtream_id' => $stream->xtreamId(),
            'name' => $stream->name(),
            'kind' => $stream->kind(),
            'source_url' => $stream->sourceUrl(),
            'description' => $stream->description(),
            'cover_url' => $stream->coverUrl(),
            'year' => $stream->year(),
            'duration' => $stream->duration(),
            'transcode_profile' => $stream->transcodeProfile(),
            'category_id' => $stream->category()?->id()->toRfc4122(),
            'category' => $stream->category()?->name(),
            'position' => $stream->position(),
            'timeshift_enabled' => $stream->timeshiftEnabled(),
            'timeshift_hours' => $stream->timeshiftHours(),
            'subtitle_url' => $stream->subtitleUrl(),
            'subtitle_language' => $stream->subtitleLanguage(),
            'server_ids' => $stream->serverIds(),
            'servers' => array_map(static fn (Server $node): array => [
                'id' => $node->id()->toRfc4122(),
                'name' => $node->name(),
                'role' => $node->role(),
                'healthy' => $node->healthy(),
            ], $stream->servers()->toArray()),
            'notes' => $stream->notes(),
            'user_agent' => $stream->userAgent(),
            'http_proxy' => $stream->httpProxy(),
            'cookie' => $stream->cookie(),
            'headers' => $stream->headers(),
            'custom_map' => $stream->customMap(),
            'auto_restart_at' => $stream->autoRestartAt(),
            'rtmp_push_url' => $stream->rtmpPushUrl(),
            'epg_offset_minutes' => $stream->epgOffsetMinutes(),
            'epg_channel_id' => $this->linkedEpgChannelId($stream),
            'options' => $stream->options(),
            'enabled' => $stream->enabled(),
            'created_at' => $stream->createdAt()->format(\DATE_ATOM),
        ];
    }

    /**
     * XUI stream editor fields shared by create and update.
     *
     * @param array<string, mixed> $data
     */
    private function applyEditor(Stream $stream, array $data, Tenant $tenant): void
    {
        $nullable = [
            'notes' => 'setNotes',
            'user_agent' => 'setUserAgent',
            'http_proxy' => 'setHttpProxy',
            'cookie' => 'setCookie',
            'headers' => 'setHeaders',
            'custom_map' => 'setCustomMap',
            'auto_restart_at' => 'setAutoRestartAt',
            'rtmp_push_url' => 'setRtmpPushUrl',
        ];
        foreach ($nullable as $key => $setter) {
            if (array_key_exists($key, $data)) {
                $stream->{$setter}($data[$key] !== null && $data[$key] !== '' ? (string) $data[$key] : null);
            }
        }
        if (array_key_exists('epg_offset_minutes', $data)) {
            $stream->setEpgOffsetMinutes((int) $data['epg_offset_minutes']);
        }
        if (array_key_exists('options', $data) && is_array($data['options'])) {
            $stream->setOptions($data['options']);
        }
        if (array_key_exists('epg_channel_id', $data)) {
            $this->linkEpgChannel($stream, $data['epg_channel_id'], $tenant);
        }
    }

    private function linkEpgChannel(Stream $stream, mixed $channelId, Tenant $tenant): void
    {
        // Detach any channel currently pointing at this stream.
        $current = $this->em->getRepository(EpgChannel::class)->findOneBy(['stream' => $stream]);
        if ($current instanceof EpgChannel) {
            $current->setStream(null);
        }
        if ($channelId === null || $channelId === '') {
            return;
        }
        try {
            $uuid = \Symfony\Component\Uid\Uuid::fromString((string) $channelId);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('Unknown EPG channel id.');
        }
        $channel = $this->em->find(EpgChannel::class, $uuid);
        if (!$channel instanceof EpgChannel || !$channel->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException('Unknown EPG channel id.');
        }
        $channel->setStream($stream);
    }

    private function linkedEpgChannelId(Stream $stream): ?string
    {
        $channel = $this->em->getRepository(EpgChannel::class)->findOneBy(['stream' => $stream]);

        return $channel instanceof EpgChannel ? $channel->id()->toRfc4122() : null;
    }

    private function json(Request $request): mixed
    {
        return json_decode($request->getContent(), true);
    }

    /**
     * Resolve XUI-style "Streaming servers" assignment ids to tenant servers.
     *
     * @param list<mixed> $ids
     * @return list<Server>
     */
    private function resolveServers(array $ids, \App\Entity\Tenant $tenant): array
    {
        $servers = [];
        foreach ($ids as $id) {
            try {
                $uuid = \Symfony\Component\Uid\Uuid::fromString((string) $id);
            } catch (\InvalidArgumentException) {
                throw new \InvalidArgumentException('Unknown server id.');
            }
            $server = $this->em->find(Server::class, $uuid);
            if (!$server instanceof Server || !$server->tenant()->id()->equals($tenant->id())) {
                throw new \InvalidArgumentException('Unknown server id.');
            }
            $servers[] = $server;
        }

        return $servers;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyPlacement(Stream $stream, array $data, \App\Entity\Tenant $tenant): void
    {
        if (array_key_exists('category_id', $data)) {
            if ($data['category_id'] === null || $data['category_id'] === '') {
                $stream->setCategory(null);
            } else {
                $category = $this->em->find(Category::class, \Symfony\Component\Uid\Uuid::fromString((string) $data['category_id']));
                if (!$category instanceof Category || !$category->tenant()->id()->equals($tenant->id())) {
                    throw new \InvalidArgumentException('Category not found.');
                }
                $stream->setCategory($category);
            }
        }
        if (isset($data['position'])) {
            $stream->setPosition((int) $data['position']);
        }
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_NOT_FOUND ? 'Not Found' : 'Validation failed',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
