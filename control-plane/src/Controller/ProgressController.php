<?php

declare(strict_types=1);

namespace App\Controller;

use App\Streaming\ProgressParser;
use App\Streaming\ProgressStore;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Local progress sink for the segmentation engine: ffmpeg posts its
 * key=value progress text here (see -progress in the segment command) and
 * the payload lands as one JSON file per stream, exactly like the observed
 * engine writes `content/streams/<id>_.progress`.
 *
 * Only loopback callers are accepted: ffmpeg runs on the same host.
 */
final class ProgressController
{
    public function __construct(
        private readonly ProgressStore $progress,
    ) {
    }

    #[Route('/progress', name: 'engine_progress', methods: ['POST'])]
    public function post(Request $request): JsonResponse
    {
        $ip = (string) $request->getClientIp();
        if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
            throw new AccessDeniedHttpException('Progress reports are local-only.');
        }

        $streamId = (int) $request->query->get('stream_id', '0');
        if ($streamId <= 0) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'stream_id is required.');
        }

        $parsed = ProgressParser::parse((string) $request->getContent());
        if ($parsed === []) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'No progress keys found.');
        }

        $this->progress->write($streamId, $parsed);

        return new JsonResponse(['status' => 'ok', 'stream_id' => $streamId]);
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_UNPROCESSABLE_ENTITY ? 'invalid_payload' : 'error',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
