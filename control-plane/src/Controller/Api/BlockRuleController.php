<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\BlockRule;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class BlockRuleController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/block-rules', name: 'api_block_rules_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        if (!$this->allowed()) {
            return $this->forbidden();
        }
        $rules = $this->em->getRepository(BlockRule::class)->findBy([], ['createdAt' => 'DESC'], 500);

        return new JsonResponse(['data' => array_map($this->present(...), $rules)]);
    }

    #[Route('/api/v1/block-rules', name: 'api_block_rules_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        if (!$this->allowed()) {
            return $this->forbidden();
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }
        try {
            $rule = new BlockRule((string) ($data['type'] ?? ''), (string) ($data['value'] ?? ''), isset($data['reason']) ? (string) $data['reason'] : null);
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }
        $this->em->persist($rule);
        $this->em->flush();

        return new JsonResponse($this->present($rule), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/block-rules/{id}', name: 'api_block_rules_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        if (!$this->allowed()) {
            return $this->forbidden();
        }
        $rule = $this->find($id);
        if ($rule === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Rule not found.');
        }
        $data = json_decode($request->getContent(), true);
        if (is_array($data) && array_key_exists('enabled', $data)) {
            $rule->setEnabled((bool) $data['enabled']);
            $this->em->flush();
        }

        return new JsonResponse($this->present($rule));
    }

    #[Route('/api/v1/block-rules/{id}', name: 'api_block_rules_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        if (!$this->allowed()) {
            return $this->forbidden();
        }
        $rule = $this->find($id);
        if ($rule === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Rule not found.');
        }
        $this->em->remove($rule);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function find(string $id): ?BlockRule
    {
        try {
            $rule = $this->em->find(BlockRule::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $rule instanceof BlockRule ? $rule : null;
    }

    private function allowed(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && $this->security->isGranted('ROLE_ADMIN');
    }

    private function forbidden(): JsonResponse
    {
        return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(BlockRule $rule): array
    {
        return [
            'id' => $rule->id()->toRfc4122(),
            'type' => $rule->type(),
            'value' => $rule->value(),
            'reason' => $rule->reason(),
            'enabled' => $rule->enabled(),
            'created_at' => $rule->createdAt()->format(\DATE_ATOM),
        ];
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Error',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
