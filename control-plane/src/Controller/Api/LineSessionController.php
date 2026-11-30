<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Streaming\LineSessionService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LineSessionController
{
    public function __construct(private readonly LineSessionService $sessions)
    {
    }

    #[Route('/api/v1/line-sessions/{sessionId}/heartbeat', name: 'api_line_session_heartbeat', methods: ['POST'])]
    public function heartbeat(string $sessionId): JsonResponse
    {
        $result = $this->sessions->heartbeat($sessionId);
        if ($result === null) {
            return new JsonResponse([
                'type' => 'about:blank',
                'title' => 'Not Found',
                'status' => Response::HTTP_NOT_FOUND,
                'detail' => 'Session not found or expired.',
            ], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse(['status' => 'ok'] + $result);
    }

    #[Route('/api/v1/line-sessions/{sessionId}', name: 'api_line_session_close', methods: ['DELETE'])]
    public function close(string $sessionId): JsonResponse
    {
        return new JsonResponse(null, $this->sessions->releaseBySession($sessionId) ? Response::HTTP_NO_CONTENT : Response::HTTP_NOT_FOUND);
    }
}
