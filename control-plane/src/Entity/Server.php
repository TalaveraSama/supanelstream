<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Streaming node registry (XUI One model): the tenant's "main" server is the
 * panel host itself, "lb" nodes are load balancers that receive stream
 * assignments. Heartbeats + reported stats drive the monitoring view.
 */
#[ORM\Entity]
#[ORM\Table(name: 'servers')]
#[ORM\UniqueConstraint(name: 'uniq_servers_tenant_name', columns: ['tenant_id', 'name'])]
class Server
{
    public const ROLES = ['main', 'lb'];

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

    #[ORM\Column(name: 'ssh_port', type: 'integer', options: ['default' => 22])]
    private int $sshPort = 22;

    #[ORM\Column(name: 'ssh_user', type: 'string', length: 32, options: ['default' => 'root'])]
    private string $sshUser = 'root';

    /** @var 'pending'|'installed'|'failed'|null */
    #[ORM\Column(name: 'install_status', type: 'string', length: 16, nullable: true)]
    private ?string $installStatus = null;

    #[ORM\Column(name: 'install_detail', type: 'text', nullable: true)]
    private ?string $installDetail = null;

    #[ORM\Column(name: 'installed_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $installedAt = null;

    /** @var array<string, float|int>|null Last heartbeat stats (cpu, memory, connections, …). */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $stats = null;

    #[ORM\Column(name: 'stats_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $statsAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Stream> Streams assigned to this node (inverse side). */
    #[ORM\ManyToMany(targetEntity: Stream::class, mappedBy: 'servers')]
    private Collection $streams;

    public function __construct(Tenant $tenant, string $name, string $host, int $port, string $role = 'lb')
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
        if (!in_array($role, self::ROLES, true)) {
            throw new \InvalidArgumentException('Server role must be main or lb.');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->name = $name;
        $this->host = $host;
        $this->port = $port;
        $this->role = $role;
        $this->createdAt = new \DateTimeImmutable();
        $this->heartbeatTokenHash = hash('sha256', bin2hex(random_bytes(24)));
        $this->streams = new ArrayCollection();
        if ($role === 'main') {
            // The panel host is alive by definition while the panel runs.
            $this->installStatus = 'installed';
            $this->installDetail = 'Local panel server (main).';
            $this->installedAt = $this->createdAt;
        } else {
            // Load balancers must pass the install check before receiving traffic.
            $this->installStatus = 'pending';
        }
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
    public function sshPort(): int { return $this->sshPort; }
    public function sshUser(): string { return $this->sshUser; }
    public function installStatus(): ?string { return $this->installStatus; }
    public function installDetail(): ?string { return $this->installDetail; }
    public function installedAt(): ?\DateTimeImmutable { return $this->installedAt; }
    public function stats(): ?array { return $this->stats; }
    public function statsAt(): ?\DateTimeImmutable { return $this->statsAt; }

    /** @return Collection<int, Stream> */
    public function streams(): Collection { return $this->streams; }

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
        if (!in_array($role, self::ROLES, true)) {
            throw new \InvalidArgumentException('Server role must be main or lb.');
        }
        $this->role = $role;
    }

    public function setSsh(int $port, string $user): void
    {
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('SSH port must be between 1 and 65535.');
        }
        if ($user === '' || preg_match('/^[a-z_][a-z0-9_-]*$/i', $user) !== 1) {
            throw new \InvalidArgumentException('SSH user is invalid.');
        }
        $this->sshPort = $port;
        $this->sshUser = $user;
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

    /**
     * @param array<string, float|int> $stats
     */
    public function recordStats(array $stats): void
    {
        $clean = [];
        foreach ($stats as $key => $value) {
            if (is_string($key) && preg_match('/^[a-z_]{1,32}$/', $key) === 1 && (is_int($value) || is_float($value))) {
                $clean[$key] = $value;
            }
            if (count($clean) >= 16) {
                break;
            }
        }
        $this->stats = $clean === [] ? null : $clean;
        $this->statsAt = new \DateTimeImmutable();
    }

    public function recordInstall(bool $ok, string $detail): void
    {
        $this->installStatus = $ok ? 'installed' : 'failed';
        $this->installDetail = mb_substr($detail, 0, 2000);
        $this->installedAt = $ok ? new \DateTimeImmutable() : null;
    }

    public function markPending(): void
    {
        $this->installStatus = 'pending';
        $this->installDetail = null;
        $this->installedAt = null;
    }

    public function healthy(int $thresholdSeconds = 90): bool
    {
        if (!$this->enabled) {
            return false;
        }
        // The main server is the panel host itself: alive while the panel runs.
        if ($this->role === 'main') {
            return true;
        }

        return $this->lastSeenAt !== null
            && (time() - $this->lastSeenAt->getTimestamp()) <= $thresholdSeconds;
    }

    /** Whether this node may receive traffic from the LB registry. */
    public function routable(): bool
    {
        // null = legacy node created before the install flow; pending/failed are held back.
        return $this->enabled
            && ($this->installStatus === null || $this->installStatus === 'installed')
            && $this->healthy();
    }
}
