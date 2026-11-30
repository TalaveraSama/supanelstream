<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'drm_keys')]
#[ORM\UniqueConstraint(name: 'uniq_drm_keys_tenant_kid', columns: ['tenant_id', 'kid'])]
class DrmKey
{
    public const ALGOS = ['cenc', 'aes128'];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 80)]
    private string $name;

    #[ORM\Column(type: 'string', length: 32)]
    private string $kid;

    #[ORM\Column(type: 'string', length: 64)]
    private string $key;

    #[ORM\Column(type: 'string', length: 16)]
    private string $algo;

    #[ORM\ManyToOne(targetEntity: Stream::class)]
    #[ORM\JoinColumn(name: 'stream_id', nullable: true, onDelete: 'SET NULL')]
    private ?Stream $stream = null;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $name, string $kid, string $key, string $algo, ?Stream $stream = null)
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $kid)) {
            throw new \InvalidArgumentException('kid must be 32 lowercase hex characters (16 bytes).');
        }
        if (!preg_match('/^[0-9a-f]{32}$/', $key)) {
            throw new \InvalidArgumentException('key must be 32 lowercase hex characters (16 bytes, AES-128).');
        }
        if (!in_array($algo, self::ALGOS, true)) {
            throw new \InvalidArgumentException('algo must be cenc or aes128.');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->name = $name;
        $this->kid = $kid;
        $this->key = $key;
        $this->algo = $algo;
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

    public function name(): string
    {
        return $this->name;
    }

    public function kid(): string
    {
        return $this->kid;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function algo(): string
    {
        return $this->algo;
    }

    public function stream(): ?Stream
    {
        return $this->stream;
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
