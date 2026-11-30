<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Bouquet;
use App\Entity\BouquetItem;
use App\Entity\Stream;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BouquetController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/bouquets', name: 'api_bouquets_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $bouquets = $this->em->getRepository(Bouquet::class)->findBy(['tenant' => $tenant], ['name' => 'ASC']);

        return new JsonResponse(['data' => array_map(fn (Bouquet $bouquet): array => $this->present($bouquet), $bouquets)]);
    }

    #[Route('/api/v1/bouquets', name: 'api_bouquets_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['name'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'name is required.');
        }

        $bouquet = new Bouquet($tenant, (string) $data['name'], isset($data['description']) ? (string) $data['description'] : null);
        $this->em->persist($bouquet);
        $this->em->flush();

        return new JsonResponse($this->present($bouquet), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/bouquets/{id}', name: 'api_bouquets_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $bouquet = $this->find($id);

        return $bouquet === null
            ? $this->problem(Response::HTTP_NOT_FOUND, 'Bouquet not found.')
            : new JsonResponse($this->present($bouquet));
    }

    #[Route('/api/v1/bouquets/{id}', name: 'api_bouquets_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $bouquet = $this->find($id);
        if ($bouquet === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Bouquet not found.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }
        if (isset($data['name'])) {
            $bouquet->rename((string) $data['name']);
        }
        if (array_key_exists('description', $data)) {
            $bouquet->setDescription($data['description'] !== null ? (string) $data['description'] : null);
        }
        if (isset($data['enabled'])) {
            $bouquet->setEnabled((bool) $data['enabled']);
        }
        $this->em->flush();

        return new JsonResponse($this->present($bouquet));
    }

    #[Route('/api/v1/bouquets/{id}', name: 'api_bouquets_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $bouquet = $this->find($id);
        if ($bouquet === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Bouquet not found.');
        }

        $this->em->remove($bouquet);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/v1/bouquets/{id}/streams', name: 'api_bouquets_add_stream', methods: ['POST'])]
    public function addStream(string $id, Request $request): JsonResponse
    {
        $bouquet = $this->find($id);
        if ($bouquet === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Bouquet not found.');
        }

        $data = json_decode($request->getContent(), true);
        $streamId = is_array($data) ? ($data['stream_id'] ?? null) : null;
        if (!is_string($streamId) || $streamId === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'stream_id is required.');
        }

        try {
            $stream = $this->em->find(Stream::class, \Symfony\Component\Uid\Uuid::fromString($streamId));
        } catch (\InvalidArgumentException) {
            $stream = null;
        }
        if (!$stream instanceof Stream || !$stream->tenant()->id()->equals($bouquet->tenant()->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.');
        }

        $existing = $this->em->getRepository(BouquetItem::class)->findOneBy(['bouquet' => $bouquet, 'stream' => $stream]);
        if ($existing === null) {
            $position = count($this->em->getRepository(BouquetItem::class)->findBy(['bouquet' => $bouquet]));
            $this->em->persist(new BouquetItem($bouquet, $stream, $position));
            $this->em->flush();
        }

        return new JsonResponse($this->present($bouquet));
    }

    #[Route('/api/v1/bouquets/{id}/streams/{streamId}', name: 'api_bouquets_remove_stream', methods: ['DELETE'])]
    public function removeStream(string $id, string $streamId): JsonResponse
    {
        $bouquet = $this->find($id);
        if ($bouquet === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Bouquet not found.');
        }

        try {
            $stream = $this->em->find(Stream::class, \Symfony\Component\Uid\Uuid::fromString($streamId));
        } catch (\InvalidArgumentException) {
            $stream = null;
        }
        if ($stream instanceof Stream) {
            $item = $this->em->getRepository(BouquetItem::class)->findOneBy(['bouquet' => $bouquet, 'stream' => $stream]);
            if ($item !== null) {
                $this->em->remove($item);
                $this->em->flush();
            }
        }

        return new JsonResponse($this->present($bouquet));
    }

    private function find(string $id): ?Bouquet
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return null;
        }

        try {
            $bouquet = $this->em->find(Bouquet::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $bouquet instanceof Bouquet && $bouquet->tenant()->id()->equals($tenant->id()) ? $bouquet : null;
    }

    private function tenant(): ?Tenant
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->tenant() : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Bouquet $bouquet): array
    {
        $items = $this->em->getRepository(BouquetItem::class)->findBy(['bouquet' => $bouquet], ['position' => 'ASC']);

        return [
            'id' => $bouquet->id()->toRfc4122(),
            'name' => $bouquet->name(),
            'description' => $bouquet->description(),
            'enabled' => $bouquet->enabled(),
            'created_at' => $bouquet->createdAt()->format(\DATE_ATOM),
            'streams' => array_map(static fn (BouquetItem $item): array => [
                'id' => $item->stream()->id()->toRfc4122(),
                'name' => $item->stream()->name(),
                'kind' => $item->stream()->kind(),
            ], $items),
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
