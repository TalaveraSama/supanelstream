<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Stream;
use App\Entity\User;
use App\Service\ThumbnailService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class StreamThumbnailController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly ThumbnailService $thumbnails,
    ) {
    }

    #[Route('/api/v1/streams/{id}/thumbnail', name: 'api_stream_thumbnail_generate', methods: ['POST'])]
    public function generate(string $id): JsonResponse
    {
        $stream = $this->find($id);
        if ($stream === null) {
            return new JsonResponse(['detail' => 'Stream not found.'], 404);
        }
        try {
            $result = $this->thumbnails->generate($stream);
        } catch (\Throwable $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 500);
        }

        return new JsonResponse(['size' => $result['size'], 'url' => '/api/v1/streams/' . $stream->id()->toRfc4122() . '/thumbnail']);
    }

    #[Route('/api/v1/streams/{id}/thumbnail', name: 'api_stream_thumbnail', methods: ['GET'])]
    public function show(string $id): Response
    {
        $stream = $this->find($id);
        if ($stream === null) {
            return new JsonResponse(['detail' => 'Stream not found.'], 404);
        }
        $path = $this->thumbnails->existing($stream);
        if ($path === null) {
            return new JsonResponse(['detail' => 'Thumbnail not generated.'], 404);
        }
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'image/jpeg');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, 'stream.jpg');

        return $response;
    }

    private function find(string $id): ?Stream
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return null;
        }
        try {
            $stream = $this->em->find(Stream::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $stream instanceof Stream && $stream->tenant()->id()->equals($user->tenant()->id()) ? $stream : null;
    }
}
