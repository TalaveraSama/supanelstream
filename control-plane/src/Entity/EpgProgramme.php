<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'epg_programmes')]
#[ORM\UniqueConstraint(name: 'uniq_epg_programmes_slot', columns: ['channel_id', 'start_at'])]
class EpgProgramme
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: EpgChannel::class)]
    #[ORM\JoinColumn(name: 'channel_id', nullable: false, onDelete: 'CASCADE')]
    private EpgChannel $channel;

    #[ORM\Column(type: 'string', length: 255)]
    private string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(name: 'start_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $startAt;

    #[ORM\Column(name: 'end_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $endAt;

    public function __construct(Tenant $tenant, EpgChannel $channel, string $title, \DateTimeImmutable $startAt, \DateTimeImmutable $endAt)
    {
        if ($endAt <= $startAt) {
            throw new \InvalidArgumentException('Programme end must be after start');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->channel = $channel;
        $this->title = $title;
        $this->startAt = $startAt;
        $this->endAt = $endAt;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function channel(): EpgChannel
    {
        return $this->channel;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function startAt(): \DateTimeImmutable
    {
        return $this->startAt;
    }

    public function endAt(): \DateTimeImmutable
    {
        return $this->endAt;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function update(string $title, \DateTimeImmutable $endAt, ?string $description): void
    {
        if ($title !== '') {
            $this->title = $title;
        }
        if ($endAt > $this->startAt) {
            $this->endAt = $endAt;
        }
        $this->description = $description;
    }
}
