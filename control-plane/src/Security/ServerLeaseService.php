<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Server;
use App\Entity\ServerLease;
use Doctrine\ORM\EntityManagerInterface;

final class ServerLeaseService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @return array{lease:ServerLease,token:string}
     */
    public function issue(Server $server, int $ttlSeconds = 3600): array
    {
        $token = bin2hex(random_bytes(24));
        $lease = new ServerLease(
            $server,
            hash('sha256', $token),
            (new \DateTimeImmutable())->modify('+' . max(60, $ttlSeconds) . ' seconds')
        );
        $this->em->persist($lease);
        $this->em->flush();

        return ['lease' => $lease, 'token' => $token];
    }

    public function active(string $token): ?ServerLease
    {
        if ($token === '') {
            return null;
        }
        $lease = $this->em->getRepository(ServerLease::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);
        if (!$lease instanceof ServerLease || !$lease->active()) {
            return null;
        }

        return $lease;
    }

    public function revoke(ServerLease $lease): void
    {
        $lease->revoke();
        $this->em->flush();
    }
}
