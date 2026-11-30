<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Episode;
use App\Entity\Line;
use App\Entity\Stream;
use App\Entity\User;
use App\Service\SourceUrlPolicy;
use App\Streaming\StreamGrantService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class EpisodeController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly StreamGrantService $grants,
        private readonly SourceUrlPolicy $sources,
    ) {
    }

    #[Route('/api/v1/streams/{id}/episodes', name: 'api_episodes_list', methods: ['GET'])]
    public function list(string $id): JsonResponse
    {
        $stream = $this->stream($id);
        if ($stream === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Series not found.');
        }

        $episodes = $this->em->getRepository(Episode::class)->findBy(
            ['stream' => $stream],
            ['seasonNum' => 'ASC', 'episodeNum' => 'ASC']
        );

        return new JsonResponse(['data' => array_map($this->present(...), $episodes)]);
    }

    #[Route('/api/v1/streams/{id}/episodes', name: 'api_episodes_create', methods: ['POST'])]
    public function create(string $id, Request $request): JsonResponse
    {
        $stream = $this->stream($id);
        if ($stream === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Series not found.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['title']) || empty($data['source_url'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'title and source_url are required.');
        }

        try {
            $this->sources->assertAllowed((string) $data['source_url']);
            $episode = new Episode(
                $stream->tenant(),
                $stream,
                (int) ($data['season_num'] ?? 1),
                (int) ($data['episode_num'] ?? 1),
                (string) $data['title'],
                (string) $data['source_url'],
            );
            $episode->setDuration((int) ($data['duration'] ?? 0));
            $this->em->persist($episode);
            $this->em->flush();
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'That season/episode already exists.');
        }

        return new JsonResponse($this->present($episode), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/episodes/{id}/test-grant', name: 'api_episodes_test_grant', methods: ['POST'])]
    public function testGrant(string $id): JsonResponse
    {
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $episode = $this->find($id);
        if ($episode === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Episode not found.');
        }
        if (!$episode->enabled()) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Episode is disabled.');
        }

        return new JsonResponse(
            $this->grants->issueTest($episode->stream(), $episode->sourceUrl()),
            Response::HTTP_CREATED
        );
    }

    #[Route('/api/v1/episodes/{id}/grants', name: 'api_episodes_grant', methods: ['POST'])]
    public function grant(string $id, Request $request): JsonResponse
    {
        $episode = $this->find($id);
        $user = $this->security->getUser();
        if ($episode === null || !$user instanceof User) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Episode not found.');
        }

        $data = json_decode($request->getContent(), true);
        $lineId = is_array($data) ? ($data['line_id'] ?? null) : null;
        if (!is_string($lineId) || $lineId === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'line_id is required.');
        }

        try {
            $line = $this->em->find(Line::class, \Symfony\Component\Uid\Uuid::fromString($lineId));
        } catch (\InvalidArgumentException) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.');
        }

        if (!$line instanceof Line || !$line->tenant()->id()->equals($user->tenant()->id()) || $line->status() !== 'active') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Line is not active.');
        }

        return new JsonResponse(
            $this->grants->issueSource($episode->stream(), $line, $episode->sourceUrl()),
            Response::HTTP_CREATED
        );
    }

    #[Route('/api/v1/episodes/{id}', name: 'api_episodes_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $episode = $this->find($id);
        if ($episode === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Episode not found.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        try {
            if (isset($data['title'])) {
                $episode->setTitle((string) $data['title']);
            }
            if (isset($data['source_url'])) {
                $this->sources->assertAllowed((string) $data['source_url']);
                $episode->setSourceUrl((string) $data['source_url']);
            }
            if (isset($data['duration'])) {
                $episode->setDuration((int) $data['duration']);
            }
            if (isset($data['enabled'])) {
                $episode->setEnabled((bool) $data['enabled']);
            }
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->flush();

        return new JsonResponse($this->present($episode));
    }

    #[Route('/api/v1/episodes/{id}', name: 'api_episodes_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $episode = $this->find($id);
        if ($episode === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Episode not found.');
        }

        $this->em->remove($episode);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function stream(string $id): ?Stream
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return null;
        }

        try {
            $stream = $this->em->find(Stream::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        if (!$stream instanceof Stream || !$stream->tenant()->id()->equals($user->tenant()->id())) {
            return null;
        }

        return $stream;
    }

    private function find(string $id): ?Episode
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return null;
        }

        try {
            $episode = $this->em->find(Episode::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $episode instanceof Episode && $episode->tenant()->id()->equals($user->tenant()->id()) ? $episode : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Episode $episode): array
    {
        return [
            'id' => $episode->id()->toRfc4122(),
            'stream_id' => $episode->stream()->id()->toRfc4122(),
            'season_num' => $episode->seasonNum(),
            'episode_num' => $episode->episodeNum(),
            'title' => $episode->title(),
            'source_url' => $episode->sourceUrl(),
            'duration' => $episode->duration(),
            'enabled' => $episode->enabled(),
            'created_at' => $episode->createdAt()->format(\DATE_ATOM),
        ];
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
