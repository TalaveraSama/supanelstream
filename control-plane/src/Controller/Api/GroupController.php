<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Entity\UserGroup;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class GroupController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/groups', name: 'api_groups_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $groups = $this->em->createQuery(
            'SELECT g FROM App\\Entity\\UserGroup g WHERE g.tenant = :tenant ORDER BY g.name ASC'
        )->setParameter('tenant', $user->tenant())->getResult();
        $users = $this->em->getRepository(User::class)->findBy(['tenant' => $user->tenant()]);

        return new JsonResponse(['data' => array_map(fn (UserGroup $group): array => $this->present($group, $users), $groups)]);
    }

    #[Route('/api/v1/groups', name: 'api_groups_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['name'])) {
            return new JsonResponse(['detail' => 'name is required.'], 422);
        }
        try {
            $group = new UserGroup($user->tenant(), (string) $data['name'], is_array($data['permissions'] ?? null) ? $data['permissions'] : []);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 422);
        }
        $this->em->persist($group);
        $this->em->flush();

        return new JsonResponse($this->present($group, []), 201);
    }

    #[Route('/api/v1/groups/{id}', name: 'api_groups_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $group = $this->find($id);
        if ($group === null) {
            return new JsonResponse(['detail' => 'Group not found.'], 404);
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['detail' => 'Invalid JSON body.'], 422);
        }
        try {
            if (isset($data['name'])) {
                $group->rename((string) $data['name']);
            }
            if (is_array($data['permissions'] ?? null)) {
                $group->setPermissions($data['permissions']);
            }
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 422);
        }
        $this->em->flush();

        return new JsonResponse($this->present($group, []));
    }

    #[Route('/api/v1/groups/{id}', name: 'api_groups_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $group = $this->find($id);
        if ($group === null) {
            return new JsonResponse(['detail' => 'Group not found.'], 404);
        }
        $this->em->remove($group);
        $this->em->flush();

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/groups/{id}/users/{userId}', name: 'api_groups_assign', methods: ['POST'])]
    public function assign(string $id, string $userId): JsonResponse
    {
        $group = $this->find($id);
        $user = $this->findUser($userId);
        if ($group === null || $user === null) {
            return new JsonResponse(['detail' => 'Group or user not found.'], 404);
        }
        $user->addGroup($group);
        $this->em->flush();

        return new JsonResponse(['assigned' => true]);
    }

    #[Route('/api/v1/groups/{id}/users/{userId}', name: 'api_groups_unassign', methods: ['DELETE'])]
    public function unassign(string $id, string $userId): JsonResponse
    {
        $group = $this->find($id);
        $user = $this->findUser($userId);
        if ($group === null || $user === null) {
            return new JsonResponse(['detail' => 'Group or user not found.'], 404);
        }
        $user->removeGroup($group);
        $this->em->flush();

        return new JsonResponse(['assigned' => false]);
    }

    private function find(string $id): ?UserGroup
    {
        $user = $this->user();
        if ($user === null || !$this->security->isGranted('ROLE_ADMIN')) {
            return null;
        }
        try {
            $group = $this->em->find(UserGroup::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $group instanceof UserGroup && $group->tenant()->id()->equals($user->tenant()->id()) ? $group : null;
    }

    private function findUser(string $id): ?User
    {
        $actor = $this->user();
        if ($actor === null) {
            return null;
        }
        try {
            $user = $this->em->find(User::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $user instanceof User && $user->tenant()->id()->equals($actor->tenant()->id()) ? $user : null;
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * @param list<User> $users
     *
     * @return array<string, mixed>
     */
    private function present(UserGroup $group, array $users): array
    {
        $members = [];
        foreach ($users as $user) {
            foreach ($user->groups() as $candidate) {
                if ($candidate->id()->equals($group->id())) {
                    $members[] = $user->email();
                    break;
                }
            }
        }

        return [
            'id' => $group->id()->toRfc4122(),
            'name' => $group->name(),
            'permissions' => $group->permissions(),
            'members' => $members,
            'created_at' => $group->createdAt()->format(\DATE_ATOM),
        ];
    }
}
