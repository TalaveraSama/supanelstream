<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Bouquet;
use App\Entity\Line;
use App\Entity\LineBouquet;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LineController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/lines', name: 'api_lines_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $page = max(1, (int) $request->query->get('page', 1));
        $perPage = min(100, max(1, (int) $request->query->get('per_page', 25)));
        $repository = $this->em->getRepository(Line::class);

        $criteria = ['tenant' => $tenant];
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            $actor = $this->security->getUser();
            $criteria['owner'] = $actor instanceof User ? $actor : null;
        }
        $lines = $repository->findBy($criteria, ['createdAt' => 'DESC'], $perPage, ($page - 1) * $perPage);
        $total = $repository->count($criteria);

        return new JsonResponse([
            'data' => array_map($this->present(...), $lines),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
        ]);
    }

    #[Route('/api/v1/lines', name: 'api_lines_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $data = $this->json($request);
        if (!is_array($data) || empty($data['username'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Username is required.');
        }
        if (!preg_match('/^[A-Za-z0-9_.-]{3,64}$/', (string) $data['username'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Username must be 3-64 safe characters.');
        }

        $maxConnections = (int) ($data['max_connections'] ?? 1);
        if ($maxConnections < 1 || $maxConnections > 100) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'max_connections must be between 1 and 100.');
        }

        $secret = (string) ($data['password'] ?? '');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(8));
        }
        if (strlen($secret) < 8) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Password must be at least 8 characters.');
        }

        $line = new Line($tenant, (string) $data['username'], password_hash($secret, PASSWORD_ARGON2ID), $maxConnections);

        try {
            if (array_key_exists('allowed_ips', $data)) {
                $line->setAllowedIps(is_array($data['allowed_ips']) || is_string($data['allowed_ips']) ? $data['allowed_ips'] : null);
            }
            if (array_key_exists('allowed_user_agents', $data)) {
                $line->setAllowedUserAgents(is_array($data['allowed_user_agents']) || is_string($data['allowed_user_agents']) ? $data['allowed_user_agents'] : null);
            }
            if (isset($data['connection_policy'])) {
                $line->setConnectionPolicy((string) $data['connection_policy']);
            }
            if (array_key_exists('mac_address', $data)) {
                $line->setMacAddress($data['mac_address'] !== null ? (string) $data['mac_address'] : null);
            }
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $owner = null;
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            $actor = $this->security->getUser();
            $owner = $actor instanceof User ? $actor : null;
        } elseif (!empty($data['owner_id'])) {
            try {
                $candidate = $this->em->find(User::class, \Symfony\Component\Uid\Uuid::fromString((string) $data['owner_id']));
            } catch (\InvalidArgumentException) {
                $candidate = null;
            }
            if (!$candidate instanceof User || !$candidate->tenant()->id()->equals($tenant->id())) {
                return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Owner user not found.');
            }
            $owner = $candidate;
        }
        $line->setOwner($owner);

        if (!empty($data['expires_at'])) {
            try {
                $line->setExpiresAt(new \DateTimeImmutable((string) $data['expires_at']));
            } catch (\Exception) {
                return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid expires_at.');
            }
        }

        $this->em->persist($line);
        $this->em->flush();

        return new JsonResponse($this->present($line) + ['secret' => $secret], Response::HTTP_CREATED);
    }

    #[Route('/api/v1/lines/bulk', name: 'api_lines_bulk', methods: ['POST'])]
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
            $line = $this->em->find(Line::class, \Symfony\Component\Uid\Uuid::fromString($id));
            if (!$line instanceof Line || !$line->tenant()->id()->equals($tenant->id())) {
                continue;
            }
            $line->setEnabled($action === 'enable');
            $updated++;
        }
        $this->em->flush();

        return new JsonResponse(['updated' => $updated, 'action' => $action]);
    }

    #[Route('/api/v1/lines/{id}', name: 'api_lines_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $line = $this->find($id);

        return $line === null
            ? $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.')
            : new JsonResponse($this->present($line));
    }

    #[Route('/api/v1/lines/{id}', name: 'api_lines_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $line = $this->find($id);
        if ($line === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.');
        }

        $data = $this->json($request);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        if (isset($data['max_connections'])) {
            try {
                $line->setMaxConnections((int) $data['max_connections']);
            } catch (\InvalidArgumentException $exception) {
                return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
            }
        }
        if (array_key_exists('expires_at', $data)) {
            try {
                $line->setExpiresAt($data['expires_at'] !== null ? new \DateTimeImmutable((string) $data['expires_at']) : null);
            } catch (\Exception) {
                return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid expires_at.');
            }
        }
        if (isset($data['status'])) {
            $line->setEnabled($data['status'] === 'active');
        }
        if (array_key_exists('allowed_ips', $data)) {
            try {
                $line->setAllowedIps(is_array($data['allowed_ips']) || is_string($data['allowed_ips']) ? $data['allowed_ips'] : null);
            } catch (\InvalidArgumentException $exception) {
                return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
            }
        }
        if (array_key_exists('allowed_user_agents', $data)) {
            try {
                $line->setAllowedUserAgents(is_array($data['allowed_user_agents']) || is_string($data['allowed_user_agents']) ? $data['allowed_user_agents'] : null);
            } catch (\InvalidArgumentException $exception) {
                return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
            }
        }
        if (isset($data['connection_policy'])) {
            try {
                $line->setConnectionPolicy((string) $data['connection_policy']);
            } catch (\InvalidArgumentException $exception) {
                return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
            }
        }
        if (array_key_exists('mac_address', $data)) {
            try {
                $line->setMacAddress($data['mac_address'] !== null ? (string) $data['mac_address'] : null);
            } catch (\InvalidArgumentException $exception) {
                return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
            }
        }
        if (!empty($data['password'])) {
            $line->setSecretHash(password_hash((string) $data['password'], PASSWORD_ARGON2ID));
        }

        $this->em->flush();

        return new JsonResponse($this->present($line));
    }

    #[Route('/api/v1/lines/{id}', name: 'api_lines_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $line = $this->find($id);
        if ($line === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.');
        }

        $this->em->remove($line);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/v1/lines/{id}/bouquets', name: 'api_line_bouquets_list', methods: ['GET'])]
    public function bouquets(string $id): JsonResponse
    {
        $line = $this->find($id);

        return $line === null
            ? $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.')
            : new JsonResponse(['data' => $this->assignedBouquets($line)]);
    }

    #[Route('/api/v1/lines/{id}/bouquets', name: 'api_line_bouquets_add', methods: ['POST'])]
    public function addBouquet(string $id, Request $request): JsonResponse
    {
        $line = $this->find($id);
        if ($line === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.');
        }

        $data = json_decode($request->getContent(), true);
        $bouquetId = is_array($data) ? ($data['bouquet_id'] ?? null) : null;
        if (!is_string($bouquetId) || $bouquetId === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'bouquet_id is required.');
        }

        try {
            $bouquet = $this->em->find(Bouquet::class, \Symfony\Component\Uid\Uuid::fromString($bouquetId));
        } catch (\InvalidArgumentException) {
            $bouquet = null;
        }
        if (!$bouquet instanceof Bouquet || !$bouquet->tenant()->id()->equals($line->tenant()->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Bouquet not found.');
        }

        $existing = $this->em->getRepository(LineBouquet::class)->findOneBy(['line' => $line, 'bouquet' => $bouquet]);
        if ($existing === null) {
            $this->em->persist(new LineBouquet($line, $bouquet));
            $this->em->flush();
        }

        return new JsonResponse(['data' => $this->assignedBouquets($line)]);
    }

    #[Route('/api/v1/lines/{id}/bouquets/{bouquetId}', name: 'api_line_bouquets_remove', methods: ['DELETE'])]
    public function removeBouquet(string $id, string $bouquetId): JsonResponse
    {
        $line = $this->find($id);
        if ($line === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.');
        }

        try {
            $bouquet = $this->em->find(Bouquet::class, \Symfony\Component\Uid\Uuid::fromString($bouquetId));
        } catch (\InvalidArgumentException) {
            $bouquet = null;
        }
        if ($bouquet instanceof Bouquet) {
            $link = $this->em->getRepository(LineBouquet::class)->findOneBy(['line' => $line, 'bouquet' => $bouquet]);
            if ($link !== null) {
                $this->em->remove($link);
                $this->em->flush();
            }
        }

        return new JsonResponse(['data' => $this->assignedBouquets($line)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function assignedBouquets(Line $line): array
    {
        $links = $this->em->getRepository(LineBouquet::class)->findBy(['line' => $line]);

        return array_map(static fn (LineBouquet $link): array => [
            'id' => $link->bouquet()->id()->toRfc4122(),
            'name' => $link->bouquet()->name(),
        ], $links);
    }

    private function find(string $id): ?Line
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return null;
        }

        try {
            $line = $this->em->find(Line::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        if (!$line instanceof Line || !$line->tenant()->id()->equals($tenant->id())) {
            return null;
        }
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            $actor = $this->security->getUser();
            if (!$actor instanceof User || $line->owner() === null || !$line->owner()->id()->equals($actor->id())) {
                return null;
            }
        }

        return $line;
    }

    private function tenant(): ?Tenant
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->tenant() : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Line $line): array
    {
        return [
            'id' => $line->id()->toRfc4122(),
            'username' => $line->username(),
            'access_token' => $line->accessToken(),
            'max_connections' => $line->maxConnections(),
            'connection_policy' => $line->connectionPolicy(),
            'mac_address' => $line->macAddress(),
            'allowed_ips' => $line->allowedIps(),
            'allowed_user_agents' => $line->allowedUserAgents(),
            'expires_at' => $line->expiresAt()?->format(\DATE_ATOM),
            'status' => $line->status(),
            'owner_id' => $line->owner()?->id()->toRfc4122(),
            'owner_email' => $line->owner()?->email(),
            'created_at' => $line->createdAt()->format(\DATE_ATOM),
        ];
    }

    private function json(Request $request): mixed
    {
        return json_decode($request->getContent(), true);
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
