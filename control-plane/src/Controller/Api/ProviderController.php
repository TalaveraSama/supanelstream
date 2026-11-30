<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Provider;
use App\Entity\User;
use App\Service\ProviderHealthService;
use App\Service\ProviderImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class ProviderController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly ProviderHealthService $health,
        private readonly ProviderImportService $importer,
    ) {
    }

    #[Route('/api/v1/providers', name: 'api_providers_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $items = $this->em->getRepository(Provider::class)->findBy(['tenant' => $user->tenant()], ['name' => 'ASC']);

        return new JsonResponse(['data' => array_map($this->present(...), $items)]);
    }

    #[Route('/api/v1/providers', name: 'api_providers_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['detail' => 'Invalid JSON body.'], 422);
        }
        try {
            $provider = new Provider($user->tenant(), (string) ($data['name'] ?? ''), (string) ($data['kind'] ?? 'm3u'), (string) ($data['url'] ?? ''));
            $provider->setEnabled((bool) ($data['enabled'] ?? true));
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 422);
        }
        $this->em->persist($provider);
        $this->em->flush();

        return new JsonResponse($this->present($provider), 201);
    }

    #[Route('/api/v1/providers/{id}', name: 'api_providers_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $provider = $this->find($id);
        if ($provider === null) {
            return new JsonResponse(['detail' => 'Provider not found.'], 404);
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['detail' => 'Invalid JSON body.'], 422);
        }
        try {
            if (isset($data['name'])) $provider->rename((string) $data['name']);
            if (isset($data['kind'])) $provider->setKind((string) $data['kind']);
            if (isset($data['url'])) $provider->setUrl((string) $data['url']);
            if (isset($data['enabled'])) $provider->setEnabled((bool) $data['enabled']);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 422);
        }
        $this->em->flush();

        return new JsonResponse($this->present($provider));
    }

    #[Route('/api/v1/providers/{id}', name: 'api_providers_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $provider = $this->find($id);
        if ($provider === null) {
            return new JsonResponse(['detail' => 'Provider not found.'], 404);
        }
        $this->em->remove($provider);
        $this->em->flush();

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/providers/{id}/import', name: 'api_providers_import', methods: ['POST'])]
    public function import(string $id): JsonResponse
    {
        $provider = $this->find($id);
        if ($provider === null) {
            return new JsonResponse(['detail' => 'Provider not found.'], 404);
        }
        $result = $this->importer->import($provider);

        return new JsonResponse($result, $result['error'] === null ? 200 : 422);
    }

    #[Route('/api/v1/providers/{id}/check', name: 'api_providers_check', methods: ['POST'])]
    public function check(string $id): JsonResponse
    {
        $provider = $this->find($id);
        if ($provider === null) {
            return new JsonResponse(['detail' => 'Provider not found.'], 404);
        }

        $this->health->check($provider);
        $this->em->flush();

        return new JsonResponse($this->present($provider), $provider->lastStatus() === 'ok' ? 200 : 502);
    }

    private function find(string $id): ?Provider
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return null;
        }
        try {
            $provider = $this->em->find(Provider::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $provider instanceof Provider && $provider->tenant()->id()->equals($user->tenant()->id()) ? $provider : null;
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Provider $provider): array
    {
        return [
            'id' => $provider->id()->toRfc4122(),
            'name' => $provider->name(),
            'kind' => $provider->kind(),
            'url' => $provider->url(),
            'enabled' => $provider->enabled(),
            'last_status' => $provider->lastStatus(),
            'last_error' => $provider->lastError(),
            'last_check_at' => $provider->lastCheckAt()?->format(\DATE_ATOM),
            'created_at' => $provider->createdAt()->format(\DATE_ATOM),
        ];
    }
}
