<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'plans')]
class Plan
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'price_cents', type: 'integer')]
    private int $priceCents;

    #[ORM\Column(name: 'duration_days', type: 'smallint')]
    private int $durationDays;

    #[ORM\Column(name: 'max_connections', type: 'smallint')]
    private int $maxConnections;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $name, int $priceCents, int $durationDays, int $maxConnections)
    {
        if ($priceCents < 0 || $durationDays < 1 || $maxConnections < 1) {
            throw new \InvalidArgumentException('Invalid plan values');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->name = $name;
        $this->priceCents = $priceCents;
        $this->durationDays = $durationDays;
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

    public function name(): string
    {
        return $this->name;
    }

    public function priceCents(): int
    {
        return $this->priceCents;
    }

    public function durationDays(): int
    {
        return $this->durationDays;
    }

    public function maxConnections(): int
    {
        return $this->maxConnections;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }
}
