<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\LoginAttempt;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Persistent failed-login accounting. A login is blocked when the same email
 * or the same source IP produced MAX_ATTEMPTS failures inside the window.
 */
final class LoginAttemptService
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_SECONDS = 900;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly int $maxAttempts = self::MAX_ATTEMPTS,
        private readonly int $windowSeconds = self::WINDOW_SECONDS,
    ) {
    }

    public function record(string $email, ?string $ip): void
    {
        $this->em->persist(new LoginAttempt($email, $ip));
        $this->em->flush();
    }

    public function blocked(string $email, ?string $ip): bool
    {
        $since = (new \DateTimeImmutable())->modify('-' . $this->windowSeconds . ' seconds');
        $emailCount = (int) $this->em->createQuery(
            'SELECT COUNT(a.id) FROM App\\Entity\\LoginAttempt a WHERE a.createdAt >= :since AND a.email = :email'
        )->setParameter('since', $since)
            ->setParameter('email', strtolower(trim($email)))
            ->getSingleScalarResult();
        if ($emailCount >= $this->maxAttempts) {
            return true;
        }

        if ($ip !== null) {
            $ipCount = (int) $this->em->createQuery(
                'SELECT COUNT(a.id) FROM App\\Entity\\LoginAttempt a WHERE a.createdAt >= :since AND a.ip = :ip'
            )->setParameter('since', $since)->setParameter('ip', $ip)->getSingleScalarResult();

            return $ipCount >= $this->maxAttempts;
        }

        return false;
    }

    public function clear(string $email, ?string $ip): void
    {
        $this->em->createQuery(
            'DELETE FROM App\\Entity\\LoginAttempt a WHERE a.email = :email'
        )->setParameter('email', strtolower(trim($email)))->execute();
        if ($ip !== null) {
            $this->em->createQuery(
                'DELETE FROM App\\Entity\\LoginAttempt a WHERE a.ip = :ip'
            )->setParameter('ip', $ip)->execute();
        }
    }
}
