<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'server_leases')]
#[ORM\Index(name: 'idx_server_leases_token', columns: ['token_hash'])]
class ServerLease
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Server::class)]
    #[ORM\JoinColumn(name: 'server_id', nullable: false, onDelete: 'CASCADE')]
    private Server $server;

    #[ORM\Column(name: 'token_hash', type: 'string', length: 64, unique: true)]
    private string $tokenHash;

    #[ORM\Column(name: 'issued_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $issuedAt;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'revoked_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    public function __construct(Server $server, string $tokenHash, \DateTimeImmutable $expiresAt)
    {
        $this->id = Uuid::v7();
        $this->server = $server;
        $this->tokenHash = $tokenHash;
        $this->issuedAt = new \DateTimeImmutable();
        $this->expiresAt = $expiresAt;
    }

    public function id(): Uuid { return $this->id; }
    public function server(): Server { return $this->server; }
    public function tokenHash(): string { return $this->tokenHash; }
    public function issuedAt(): \DateTimeImmutable { return $this->issuedAt; }
    public function expiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function revokedAt(): ?\DateTimeImmutable { return $this->revokedAt; }

    public function revoke(): void
    {
        $this->revokedAt = new \DateTimeImmutable();
    }

    public function active(): bool
    {
        return $this->revokedAt === null && $this->expiresAt > new \DateTimeImmutable();
    }
}
