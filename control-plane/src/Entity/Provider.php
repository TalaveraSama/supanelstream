<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'providers')]
#[ORM\UniqueConstraint(name: 'uniq_providers_tenant_name', columns: ['tenant_id', 'name'])]
class Provider
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(type: 'string', length: 20)]
    private string $kind;

    #[ORM\Column(type: 'string', length: 500)]
    private string $url;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'last_check_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastCheckAt = null;

    #[ORM\Column(name: 'last_status', type: 'string', length: 20)]
    private string $lastStatus = 'unknown';

    #[ORM\Column(name: 'last_error', type: 'text', nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $name, string $kind, string $url)
    {
        $name = trim($name);
        $url = trim($url);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('Provider name is required (max 120).');
        }
        if (!in_array($kind, ['m3u', 'xtream', 'xmltv'], true)) {
            throw new \InvalidArgumentException('Provider kind must be m3u, xtream or xmltv.');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Provider URL must be http(s).');
        }
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->name = $name;
        $this->kind = $kind;
        $this->url = $url;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function tenant(): Tenant { return $this->tenant; }
    public function name(): string { return $this->name; }
    public function kind(): string { return $this->kind; }
    public function url(): string { return $this->url; }
    public function enabled(): bool { return $this->enabled; }
    public function lastCheckAt(): ?\DateTimeImmutable { return $this->lastCheckAt; }
    public function lastStatus(): string { return $this->lastStatus; }
    public function lastError(): ?string { return $this->lastError; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Provider name is required.');
        }
        $this->name = $name;
    }

    public function setKind(string $kind): void
    {
        if (!in_array($kind, ['m3u', 'xtream', 'xmltv'], true)) {
            throw new \InvalidArgumentException('Invalid provider kind.');
        }
        $this->kind = $kind;
    }

    public function setUrl(string $url): void
    {
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new \InvalidArgumentException('Provider URL must be http(s).');
        }
        $this->url = $url;
    }

    public function setEnabled(bool $enabled): void { $this->enabled = $enabled; }

    public function markCheck(string $status, ?string $error = null): void
    {
        $this->lastCheckAt = new \DateTimeImmutable();
        $this->lastStatus = $status;
        $this->lastError = $error !== null ? mb_substr($error, 0, 2000) : null;
    }
}
