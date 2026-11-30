<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'servers')]
#[ORM\UniqueConstraint(name: 'uniq_servers_tenant_name', columns: ['tenant_id', 'name'])]
class Server
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 80)]
    private string $name;

    #[ORM\Column(type: 'string', length: 190)]
    private string $host;

    #[ORM\Column(type: 'integer')]
    private int $port;

    #[ORM\Column(type: 'string', length: 20)]
    private string $role;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'heartbeat_token_hash', type: 'string', length: 64)]
    private string $heartbeatTokenHash;

    #[ORM\Column(name: 'last_seen_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $name, string $host, int $port, string $role = 'edge')
    {
        if ($name === '') {
            throw new \InvalidArgumentException('Server name is required.');
        }
        if ($host === '') {
            throw new \InvalidArgumentException('Server host is required.');
        }
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('Server port must be between 1 and 65535.');
        }
        if (!in_array($role, ['main', 'edge'], true)) {
            throw new \InvalidArgumentException('Server role must be main or edge.');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->name = $name;
        $this->host = $host;
        $this->port = $port;
        $this->role = $role;
        $this->createdAt = new \DateTimeImmutable();
        $this->heartbeatTokenHash = hash('sha256', bin2hex(random_bytes(24)));
    }

    public function id(): Uuid { return $this->id; }
    public function tenant(): Tenant { return $this->tenant; }
    public function name(): string { return $this->name; }
    public function host(): string { return $this->host; }
    public function port(): int { return $this->port; }
    public function role(): string { return $this->role; }
    public function enabled(): bool { return $this->enabled; }
    public function lastSeenAt(): ?\DateTimeImmutable { return $this->lastSeenAt; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }
    public function heartbeatTokenHash(): string { return $this->heartbeatTokenHash; }

    public function rename(string $name): void
    {
        if ($name === '') {
            throw new \InvalidArgumentException('Server name is required.');
        }
        $this->name = $name;
    }

    public function setEndpoint(string $host, int $port): void
    {
        if ($host === '') {
            throw new \InvalidArgumentException('Server host is required.');
        }
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('Server port must be between 1 and 65535.');
        }
        $this->host = $host;
        $this->port = $port;
    }

    public function setRole(string $role): void
    {
        if (!in_array($role, ['main', 'edge'], true)) {
            throw new \InvalidArgumentException('Server role must be main or edge.');
        }
        $this->role = $role;
    }

    public function setEnabled(bool $enabled): void { $this->enabled = $enabled; }

    public function setHeartbeatTokenHash(string $hash): void
    {
        $this->heartbeatTokenHash = $hash;
    }

    public function touch(): void
    {
        $this->lastSeenAt = new \DateTimeImmutable();
    }

    public function healthy(int $thresholdSeconds = 90): bool
    {
        return $this->enabled
            && $this->lastSeenAt !== null
            && (time() - $this->lastSeenAt->getTimestamp()) <= $thresholdSeconds;
    }
}
