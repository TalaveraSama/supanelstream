<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Recording;
use App\Entity\Stream;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class RecordingController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly string $recordingsDir,
    ) {
    }

    #[Route('/api/v1/recordings', name: 'api_recordings_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $items = $this->em->getRepository(Recording::class)->findBy(['tenant' => $user->tenant()], ['startsAt' => 'DESC'], 100);

        return new JsonResponse(['data' => array_map($this->present(...), $items)]);
    }

    #[Route('/api/v1/recordings', name: 'api_recordings_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['stream_id'])) {
            return new JsonResponse(['detail' => 'stream_id is required.'], 422);
        }
        try {
            $stream = $this->em->find(Stream::class, Uuid::fromString((string) $data['stream_id']));
        } catch (\InvalidArgumentException) {
            $stream = null;
        }
        if (!$stream instanceof Stream || !$stream->tenant()->id()->equals($user->tenant()->id())) {
            return new JsonResponse(['detail' => 'Stream not found.'], 404);
        }
        $startsAt = new \DateTimeImmutable();
        if (!empty($data['starts_at'])) {
            try {
                $startsAt = new \DateTimeImmutable((string) $data['starts_at']);
            } catch (\Exception) {
                return new JsonResponse(['detail' => 'Invalid starts_at.'], 422);
            }
        }
        try {
            $recording = new Recording($user->tenant(), $stream, $user, $startsAt, (int) ($data['duration_seconds'] ?? 60));
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 422);
        }
        $this->em->persist($recording);
        $this->em->flush();

        return new JsonResponse($this->present($recording), 201);
    }

    #[Route('/api/v1/recordings/{id}/download', name: 'api_recordings_download', methods: ['GET'])]
    public function download(string $id): Response
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $recording = $this->find($id, $user);
        if ($recording === null) {
            return new JsonResponse(['detail' => 'Recording not found.'], 404);
        }
        $path = $recording->outputPath();
        if ($path === null || !is_file($path)) {
            return new JsonResponse(['detail' => 'Recording file missing.'], 404);
        }
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'video/mp2t');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'recording-' . $recording->id()->toRfc4122() . '.ts');

        return $response;
    }

    #[Route('/api/v1/recordings/{id}', name: 'api_recordings_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $recording = $this->find($id, $user);
        if ($recording === null) {
            return new JsonResponse(['detail' => 'Recording not found.'], 404);
        }
        if ($recording->outputPath() !== null && is_file($recording->outputPath())) {
            @unlink($recording->outputPath());
        }
        $this->em->remove($recording);
        $this->em->flush();

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/recordings/{id}/cancel', name: 'api_recordings_cancel', methods: ['POST'])]
    public function cancel(string $id): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        try {
            $recording = $this->em->find(Recording::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $recording = null;
        }
        if (!$recording instanceof Recording || !$recording->tenant()->id()->equals($user->tenant()->id())) {
            return new JsonResponse(['detail' => 'Recording not found.'], 404);
        }
        if ($recording->status() === 'scheduled') {
            $recording->cancel();
            $this->em->flush();
        }

        return new JsonResponse($this->present($recording));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Recording $recording): array
    {
        return [
            'id' => $recording->id()->toRfc4122(),
            'stream_id' => $recording->stream()->id()->toRfc4122(),
            'stream' => $recording->stream()->name(),
            'starts_at' => $recording->startsAt()->format(\DATE_ATOM),
            'duration_seconds' => $recording->durationSeconds(),
            'status' => $recording->status(),
            'output_path' => $recording->outputPath(),
            'error' => $recording->error(),
            'created_at' => $recording->createdAt()->format(\DATE_ATOM),
        ];
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    private function find(string $id, User $user): ?Recording
    {
        try {
            $recording = $this->em->find(Recording::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $recording instanceof Recording && $recording->tenant()->id()->equals($user->tenant()->id()) ? $recording : null;
    }
}
