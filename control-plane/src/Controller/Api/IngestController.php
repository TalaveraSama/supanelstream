<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Stream;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class IngestController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/streams/{id}/ingest', name: 'api_stream_ingest', methods: ['GET'])]
    public function info(string $id, Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['detail' => 'Authentication required.'], 401);
        }
        try {
            $stream = $this->em->find(Stream::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $stream = null;
        }
        if (!$stream instanceof Stream || !$stream->tenant()->id()->equals($user->tenant()->id())) {
            return new JsonResponse(['detail' => 'Stream not found.'], 404);
        }
        $key = $stream->ensureIngestKey();
        $this->em->flush();

        return new JsonResponse([
            'key' => $key,
            'rtmp_url' => 'rtmp://' . $request->getHost() . '/live/' . $key,
            'hls_url' => '/ingest/' . $key . '.m3u8',
        ]);
    }

    #[Route('/api/v1/ingest/authorize', name: 'api_ingest_authorize', methods: ['POST'])]
    public function authorize(Request $request): JsonResponse
    {
        $name = (string) $request->request->get('name', '');
        if ($name === '') {
            return new JsonResponse(['detail' => 'name is required.'], 422);
        }
        $stream = $this->em->getRepository(Stream::class)->findOneBy(['ingestKey' => $name]);
        if (!$stream instanceof Stream || !$stream->enabled()) {
            return new JsonResponse(['detail' => 'Unknown or disabled ingest key.'], 403);
        }

        return new JsonResponse(['status' => 'ok', 'stream' => $stream->name()]);
    }
}
