<?php

declare(strict_types=1);

namespace App\Streaming;

use App\Entity\Line;
use App\Entity\LineSession;
use App\Entity\Stream;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Enforces max_connections at grant time. The line row is locked, expired
 * sessions are purged and the active count is checked in one transaction, so
 * two simultaneous grants cannot both take the last slot.
 */
final class LineSessionService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly int $ttl = 300,
    ) {
        if ($this->ttl < 30) {
            throw new \InvalidArgumentException('Line session TTL must be at least 30 seconds.');
        }
    }

    /**
     * @return array{id:string,rotated:bool}|null null when the line is full and policy is reject
     */
    public function admit(Line $line, ?Stream $stream, ?string $ip): ?array
    {
        $ttl = $this->ttl;

        return $this->em->wrapInTransaction(function () use ($line, $stream, $ip, $ttl): ?array {
            $this->em->lock($line, LockMode::PESSIMISTIC_WRITE);

            $now = new \DateTimeImmutable();
            $lineId = $line->id()->toRfc4122();

            $this->em->createQuery(
                'DELETE FROM App\\Entity\\LineSession s WHERE s.lineId = :lineId AND s.expiresAt < :now'
            )->setParameter('lineId', $lineId)->setParameter('now', $now)->execute();

            $active = (int) $this->em->createQuery(
                'SELECT COUNT(s.id) FROM App\\Entity\\LineSession s WHERE s.lineId = :lineId AND s.expiresAt >= :now'
            )->setParameter('lineId', $lineId)->setParameter('now', $now)->getSingleScalarResult();

            $rotated = false;
            if ($active >= $line->maxConnections()) {
                if ($line->connectionPolicy() !== 'rotate') {
                    return null;
                }
                $oldest = $this->em->createQuery(
                    'SELECT s FROM App\\Entity\\LineSession s WHERE s.lineId = :lineId AND s.expiresAt >= :now ORDER BY s.createdAt ASC'
                )->setParameter('lineId', $lineId)->setParameter('now', $now)
                    ->setMaxResults(1)
                    ->getOneOrNullResult();
                if ($oldest instanceof LineSession) {
                    $this->em->remove($oldest);
                    $rotated = true;
                }
            }

            $sessionId = Uuid::v7()->toRfc4122();
            $session = new LineSession(
                $line,
                $sessionId,
                $stream?->id()->toRfc4122(),
                $ip !== null ? substr($ip, 0, 45) : null,
                $now->modify('+' . $ttl . ' seconds'),
            );
            $this->em->persist($session);
            $this->em->flush();

            return ['id' => $sessionId, 'rotated' => $rotated];
        });
    }

    public function release(Line $line, string $sessionId): void
    {
        $this->em->createQuery(
            'DELETE FROM App\\Entity\\LineSession s WHERE s.lineId = :lineId AND s.sessionId = :id'
        )->setParameter('lineId', $line->id()->toRfc4122())
            ->setParameter('id', $sessionId)
            ->execute();
    }

    /**
     * @return array{expires_at:string}|null null when the session does not exist or already expired
     */
    public function heartbeat(string $sessionId): ?array
    {
        $session = $this->em->getRepository(LineSession::class)->findOneBy(['sessionId' => $sessionId]);
        if (!$session instanceof LineSession) {
            return null;
        }
        if ($session->expiresAt() < new \DateTimeImmutable()) {
            $this->em->remove($session);
            $this->em->flush();

            return null;
        }

        $session->extend($this->ttl);
        $this->em->flush();

        return ['expires_at' => $session->expiresAt()->format(\DATE_ATOM)];
    }

    public function releaseBySession(string $sessionId): bool
    {
        $deleted = $this->em->createQuery(
            'DELETE FROM App\\Entity\\LineSession s WHERE s.sessionId = :id'
        )->setParameter('id', $sessionId)->execute();

        return $deleted > 0;
    }
}
