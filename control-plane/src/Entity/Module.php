<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'modules')]
#[ORM\UniqueConstraint(name: 'uniq_modules_tenant_key', columns: ['tenant_id', 'module_key'])]
class Module
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(name: 'module_key', type: 'string', length: 80)]
    private string $key;

    #[ORM\Column(type: 'string', length: 160)]
    private string $name;

    #[ORM\Column(type: 'string', length: 32)]
    private string $version;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $config = null;

    #[ORM\Column(name: 'installed_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $installedAt;

    public function __construct(Tenant $tenant, string $key, string $name, string $version, ?string $config = null)
    {
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{1,79}$/', $key)) {
            throw new \InvalidArgumentException('Module key must be lowercase letters, digits, dot, dash or underscore');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->key = $key;
        $this->name = $name;
        $this->version = $version;
        $this->config = $config;
        $this->installedAt = new \DateTimeImmutable();
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function config(): ?string
    {
        return $this->config;
    }

    public function installedAt(): \DateTimeImmutable
    {
        return $this->installedAt;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function setConfig(?string $config): void
    {
        $this->config = $config;
    }

    public function rename(string $name, string $version): void
    {
        $this->name = $name;
        $this->version = $version;
    }
}
