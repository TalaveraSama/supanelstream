<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'lines')]
#[ORM\UniqueConstraint(name: 'uniq_lines_tenant_username', columns: ['tenant_id', 'username'])]
class Line
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $owner = null;

    #[ORM\Column(type: 'string', length: 64)]
    private string $username;

    #[ORM\Column(name: 'secret_hash', type: 'string', length: 255)]
    private string $secretHash;

    #[ORM\Column(name: 'access_token', type: 'string', length: 32, unique: true)]
    private string $accessToken;

    #[ORM\Column(name: 'mac_address', type: 'string', length: 32, nullable: true)]
    private ?string $macAddress = null;

    #[ORM\Column(name: 'max_connections', type: 'smallint')]
    private int $maxConnections;

    #[ORM\Column(name: 'connection_policy', type: 'string', length: 16)]
    private string $connectionPolicy = 'reject';

    #[ORM\Column(name: 'allowed_ips', type: 'text', nullable: true)]
    private ?string $allowedIps = null;

    #[ORM\Column(name: 'allowed_user_agents', type: 'text', nullable: true)]
    private ?string $allowedUserAgents = null;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $username, string $secretHash, int $maxConnections)
    {
        if ($maxConnections < 1 || $maxConnections > 100) {
            throw new \InvalidArgumentException('maxConnections must be between 1 and 100');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->username = $username;
        $this->secretHash = $secretHash;
        $this->accessToken = bin2hex(random_bytes(16));
        $this->maxConnections = $maxConnections;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function owner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): void
    {
        $this->owner = $owner;
    }

    public function username(): string
    {
        return $this->username;
    }

    public function maxConnections(): int
    {
        return $this->maxConnections;
    }

    public function connectionPolicy(): string
    {
        return $this->connectionPolicy;
    }

    public function setConnectionPolicy(string $policy): void
    {
        if (!in_array($policy, ['reject', 'rotate'], true)) {
            throw new \InvalidArgumentException('connection_policy must be reject or rotate.');
        }
        $this->connectionPolicy = $policy;
    }

    /**
     * @return list<string>
     */
    public function allowedIps(): array
    {
        return $this->allowedIps === null || $this->allowedIps === '' ? [] : explode("\n", $this->allowedIps);
    }

    /**
     * @return list<string>
     */
    public function allowedUserAgents(): array
    {
        return $this->allowedUserAgents === null || $this->allowedUserAgents === ''
            ? []
            : explode("\n", $this->allowedUserAgents);
    }

    /**
     * @param array<int,string>|string|null $rules
     */
    public function setAllowedIps(array|string|null $rules): void
    {
        $this->allowedIps = self::normalizeRules($rules);
    }

    /**
     * @param array<int,string>|string|null $rules
     */
    public function setAllowedUserAgents(array|string|null $rules): void
    {
        $this->allowedUserAgents = self::normalizeRules($rules);
    }

    /**
     * @param array<int,string>|string|null $rules
     */
    private static function normalizeRules(array|string|null $rules): ?string
    {
        if ($rules === null) {
            return null;
        }
        $list = is_array($rules) ? $rules : preg_split('/[\r\n,]+/', $rules);
        if (!is_array($list)) {
            return null;
        }
        $list = array_values(array_filter(array_map('trim', $list), static fn (string $rule): bool => $rule !== ''));
        if (count($list) > 100) {
            throw new \InvalidArgumentException('At most 100 rules are allowed.');
        }

        return $list === [] ? null : implode("\n", array_unique($list));
    }

    public function expiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function secretHash(): string
    {
        return $this->secretHash;
    }

    public function accessToken(): string
    {
        return $this->accessToken;
    }

    public function macAddress(): ?string
    {
        return $this->macAddress;
    }

    public function setMacAddress(?string $mac): void
    {
        if ($mac === null || trim($mac) === '') {
            $this->macAddress = null;

            return;
        }
        $normalized = strtoupper(str_replace('-', ':', trim($mac)));
        if (!preg_match('/^([0-9A-F]{2}:){5}[0-9A-F]{2}$/', $normalized)) {
            throw new \InvalidArgumentException('MAC address must be AA:BB:CC:DD:EE:FF.');
        }
        $this->macAddress = $normalized;
    }

    public function regenerateAccessToken(): string
    {
        $this->accessToken = bin2hex(random_bytes(16));

        return $this->accessToken;
    }

    public function status(): string
    {
        if (!$this->enabled) {
            return 'disabled';
        }
        if ($this->expiresAt !== null && $this->expiresAt <= new \DateTimeImmutable()) {
            return 'expired';
        }

        return 'active';
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function setSecretHash(string $secretHash): void
    {
        $this->secretHash = $secretHash;
    }

    public function setMaxConnections(int $maxConnections): void
    {
        if ($maxConnections < 1 || $maxConnections > 100) {
            throw new \InvalidArgumentException('maxConnections must be between 1 and 100');
        }

        $this->maxConnections = $maxConnections;
    }

    public function setExpiresAt(?\DateTimeImmutable $expiresAt): void
    {
        $this->expiresAt = $expiresAt;
    }

    public function disable(): void
    {
        $this->enabled = false;
    }
}
