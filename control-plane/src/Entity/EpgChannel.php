<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'epg_channels')]
#[ORM\UniqueConstraint(name: 'uniq_epg_channels_tenant_epg', columns: ['tenant_id', 'epg_id'])]
class EpgChannel
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(name: 'epg_id', type: 'string', length: 128)]
    private string $epgId;

    #[ORM\Column(type: 'string', length: 255)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $icon = null;

    #[ORM\ManyToOne(targetEntity: Stream::class)]
    #[ORM\JoinColumn(name: 'stream_id', nullable: true, onDelete: 'SET NULL')]
    private ?Stream $stream = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $epgId, string $name, ?string $icon = null, ?Stream $stream = null)
    {
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->epgId = $epgId;
        $this->name = $name;
        $this->icon = $icon;
        $this->stream = $stream;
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

    public function epgId(): string
    {
        return $this->epgId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function icon(): ?string
    {
        return $this->icon;
    }

    public function stream(): ?Stream
    {
        return $this->stream;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setStream(?Stream $stream): void
    {
        $this->stream = $stream;
    }

    public function updateMeta(string $name, ?string $icon): void
    {
        if ($name !== '') {
            $this->name = $name;
        }
        $this->icon = $icon;
    }
}
