<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'audit_logs')]
#[ORM\Index(name: 'idx_audit_tenant_created', columns: ['tenant_id', 'created_at'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: true, onDelete: 'SET NULL')]
    private ?Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'actor_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $actor;

    #[ORM\Column(type: 'string', length: 10)]
    private string $method;

    #[ORM\Column(type: 'string', length: 255)]
    private string $path;

    #[ORM\Column(type: 'smallint')]
    private int $status;

    #[ORM\Column(type: 'string', length: 45, nullable: true)]
    private ?string $ip;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $detail;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(?Tenant $tenant, ?User $actor, string $method, string $path, int $status, ?string $ip, ?string $detail = null)
    {
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->actor = $actor;
        $this->method = strtoupper($method);
        $this->path = mb_substr($path, 0, 255);
        $this->status = $status;
        $this->ip = $ip !== null ? substr($ip, 0, 45) : null;
        $this->detail = $detail !== null ? mb_substr($detail, 0, 255) : null;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function tenant(): ?Tenant { return $this->tenant; }
    public function actor(): ?User { return $this->actor; }
    public function method(): string { return $this->method; }
    public function path(): string { return $this->path; }
    public function status(): int { return $this->status; }
    public function ip(): ?string { return $this->ip; }
    public function detail(): ?string { return $this->detail; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }
}
