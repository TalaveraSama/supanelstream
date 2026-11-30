<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Entity\WalletTransaction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ResellerController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    #[Route('/api/v1/resellers', name: 'api_resellers_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $actor = $this->actor();
        if ($actor === null || !$this->canManage($actor)) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $users = $this->em->getRepository(User::class)->findBy(['tenant' => $actor->tenant()], ['email' => 'ASC']);
        $resellers = array_filter($users, static fn (User $user): bool => in_array('ROLE_RESELLER', $user->getRoles(), true));

        return new JsonResponse(['data' => array_map($this->present(...), $resellers)]);
    }

    #[Route('/api/v1/resellers', name: 'api_resellers_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $actor = $this->actor();
        if ($actor === null || !$this->canManage($actor)) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['email']) || empty($data['password'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'email and password are required.');
        }
        if (strlen((string) $data['password']) < 12) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Password must be at least 12 characters.');
        }
        if ($this->em->getRepository(User::class)->findOneBy(['email' => mb_strtolower((string) $data['email'])]) !== null) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Email already exists.');
        }

        $reseller = new User($actor->tenant(), (string) $data['email'], '', ['ROLE_RESELLER']);
        $reseller->setPasswordHash($this->hasher->hashPassword($reseller, (string) $data['password']));
        $this->em->persist($reseller);
        $this->em->flush();

        return new JsonResponse($this->present($reseller), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/resellers/{id}/wallet', name: 'api_reseller_wallet', methods: ['GET'])]
    public function wallet(string $id): JsonResponse
    {
        $actor = $this->actor();
        $reseller = $this->find($id);
        if ($actor === null || $reseller === null || (!$this->canManage($actor) && !$actor->id()->equals($reseller->id()))) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Reseller not found.');
        }

        $transactions = $this->em->getRepository(WalletTransaction::class)->findBy(
            ['user' => $reseller],
            ['createdAt' => 'DESC'],
            100
        );

        return new JsonResponse([
            'balance_cents' => $reseller->creditCents(),
            'currency' => 'USD',
            'transactions' => array_map(static fn (WalletTransaction $transaction): array => [
                'id' => $transaction->id()->toRfc4122(),
                'amount_cents' => $transaction->amountCents(),
                'type' => $transaction->type(),
                'balance_after' => $transaction->balanceAfter(),
                'description' => $transaction->description(),
                'created_at' => $transaction->createdAt()->format(\DATE_ATOM),
            ], $transactions),
        ]);
    }

    #[Route('/api/v1/resellers/{id}/credit', name: 'api_reseller_credit', methods: ['POST'])]
    public function credit(string $id, Request $request): JsonResponse
    {
        return $this->adjust($id, $request, 'credit');
    }

    #[Route('/api/v1/resellers/{id}/debit', name: 'api_reseller_debit', methods: ['POST'])]
    public function debit(string $id, Request $request): JsonResponse
    {
        return $this->adjust($id, $request, 'debit');
    }

    private function adjust(string $id, Request $request, string $type): JsonResponse
    {
        $actor = $this->actor();
        $reseller = $this->find($id);
        if ($actor === null || !$this->canManage($actor) || $reseller === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Reseller not found.');
        }

        $data = json_decode($request->getContent(), true);
        $amount = is_array($data) ? (int) ($data['amount_cents'] ?? 0) : 0;
        if ($amount <= 0) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'amount_cents must be positive.');
        }

        try {
            if ($type === 'credit') {
                $reseller->addCredit($amount);
            } else {
                $reseller->debitCredit($amount);
            }
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->persist(new WalletTransaction(
            $reseller->tenant(),
            $reseller,
            $amount,
            $type,
            $reseller->creditCents(),
            isset($data['description']) ? (string) $data['description'] : null
        ));
        $this->em->flush();

        return new JsonResponse($this->present($reseller));
    }

    private function find(string $id): ?User
    {
        try {
            $user = $this->em->find(User::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        $actor = $this->actor();
        if (!$user instanceof User || $actor === null || !$user->tenant()->id()->equals($actor->tenant()->id())) {
            return null;
        }

        return in_array('ROLE_RESELLER', $user->getRoles(), true) ? $user : null;
    }

    private function actor(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    private function canManage(User $user): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        return [
            'id' => $user->id()->toRfc4122(),
            'email' => $user->email(),
            'credit_cents' => $user->creditCents(),
            'enabled' => $user->isEnabled(),
        ];
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Validation failed',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
