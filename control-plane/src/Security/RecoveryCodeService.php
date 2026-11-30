<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\RecoveryCode;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class RecoveryCodeService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @return list<string> plaintext codes, shown to the user exactly once
     */
    public function regenerate(User $user, int $count = 8): array
    {
        $this->em->createQuery(
            'DELETE FROM App\\Entity\\RecoveryCode c WHERE c.user = :user AND c.usedAt IS NULL'
        )->setParameter('user', $user)->execute();

        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $plain = strtoupper(bin2hex(random_bytes(4)));
            $codes[] = substr($plain, 0, 4) . '-' . substr($plain, 4, 4);
            $this->em->persist(new RecoveryCode($user, password_hash($plain, PASSWORD_ARGON2ID)));
        }
        $this->em->flush();

        return $codes;
    }

    public function consume(User $user, string $code): bool
    {
        $normalized = strtoupper(preg_replace('/[^A-F0-9]/i', '', $code) ?? '');
        if (strlen($normalized) !== 8) {
            return false;
        }

        $codes = $this->em->getRepository(RecoveryCode::class)->findBy(
            ['user' => $user, 'usedAt' => null],
            ['createdAt' => 'ASC']
        );
        foreach ($codes as $candidate) {
            if (password_verify($normalized, $candidate->codeHash())) {
                $updated = $this->em->createQuery(
                    'UPDATE App\\Entity\\RecoveryCode c SET c.usedAt = :now WHERE c.id = :id AND c.usedAt IS NULL'
                )->setParameter('now', new \DateTimeImmutable())
                    ->setParameter('id', $candidate->id())
                    ->execute();

                return $updated === 1;
            }
        }

        return false;
    }

    public function clear(User $user): void
    {
        $this->em->createQuery(
            'DELETE FROM App\\Entity\\RecoveryCode c WHERE c.user = :user'
        )->setParameter('user', $user)->execute();
    }

    public function activeCount(User $user): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(c.id) FROM App\\Entity\\RecoveryCode c WHERE c.user = :user AND c.usedAt IS NULL'
        )->setParameter('user', $user)->getSingleScalarResult();
    }
}
