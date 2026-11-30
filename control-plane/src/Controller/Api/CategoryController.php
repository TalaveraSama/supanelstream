<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Category;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class CategoryController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/categories', name: 'api_categories_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->user();
        if ($user === null) {
            return new JsonResponse(['detail' => 'Authentication required.'], 401);
        }
        $items = $this->em->createQuery(
            'SELECT c FROM App\\Entity\\Category c WHERE c.tenant = :tenant ORDER BY c.kind ASC, c.position ASC, c.name ASC'
        )->setParameter('tenant', $user->tenant())->getResult();

        return new JsonResponse(['data' => array_map($this->present(...), $items)]);
    }

    #[Route('/api/v1/categories', name: 'api_categories_create', methods: ['POST'])]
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
            $category = new Category($user->tenant(), (string) ($data['name'] ?? ''), (string) ($data['kind'] ?? 'live'), (int) ($data['position'] ?? 0));
            $category->setEnabled((bool) ($data['enabled'] ?? true));
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 422);
        }
        $this->em->persist($category);
        $this->em->flush();

        return new JsonResponse($this->present($category), 201);
    }

    #[Route('/api/v1/categories/{id}', name: 'api_categories_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $category = $this->find($id);
        if ($category === null) {
            return new JsonResponse(['detail' => 'Category not found.'], 404);
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['detail' => 'Invalid JSON body.'], 422);
        }
        try {
            if (isset($data['name'])) $category->rename((string) $data['name']);
            if (isset($data['position'])) $category->setPosition((int) $data['position']);
            if (isset($data['enabled'])) $category->setEnabled((bool) $data['enabled']);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 422);
        }
        $this->em->flush();

        return new JsonResponse($this->present($category));
    }

    #[Route('/api/v1/categories/{id}', name: 'api_categories_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $category = $this->find($id);
        if ($category === null) {
            return new JsonResponse(['detail' => 'Category not found.'], 404);
        }
        $this->em->remove($category);
        $this->em->flush();

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/categories/reorder', name: 'api_categories_reorder', methods: ['POST'])]
    public function reorder(Request $request): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $data = json_decode($request->getContent(), true);
        $ids = is_array($data) && isset($data['ids']) && is_array($data['ids']) ? array_values($data['ids']) : [];
        if ($ids === []) {
            return new JsonResponse(['detail' => 'ids is required.'], 422);
        }
        $position = 0;
        foreach ($ids as $id) {
            if (!is_string($id)) {
                continue;
            }
            $category = $this->em->find(Category::class, Uuid::fromString($id));
            if ($category instanceof Category && $category->tenant()->id()->equals($user->tenant()->id())) {
                $category->setPosition($position++);
            }
        }
        $this->em->flush();

        return new JsonResponse(['updated' => $position]);
    }

    private function find(string $id): ?Category
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return null;
        }
        try {
            $category = $this->em->find(Category::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $category instanceof Category && $category->tenant()->id()->equals($user->tenant()->id()) ? $category : null;
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Category $category): array
    {
        return [
            'id' => $category->id()->toRfc4122(),
            'name' => $category->name(),
            'kind' => $category->kind(),
            'position' => $category->position(),
            'enabled' => $category->enabled(),
            'created_at' => $category->createdAt()->format(\DATE_ATOM),
        ];
    }
}
