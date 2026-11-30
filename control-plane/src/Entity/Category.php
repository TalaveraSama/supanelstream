<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'categories')]
#[ORM\UniqueConstraint(name: 'uniq_categories_tenant_kind_name', columns: ['tenant_id', 'kind', 'name'])]
class Category
{
    public const KINDS = ['live', 'movie', 'series'];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(type: 'string', length: 16)]
    private string $kind;

    #[ORM\Column(type: 'integer')]
    private int $position = 0;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $name, string $kind, int $position = 0)
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('Category name is required (max 120).');
        }
        if (!in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Category kind must be live, movie or series.');
        }
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->name = $name;
        $this->kind = $kind;
        $this->position = max(0, $position);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function tenant(): Tenant { return $this->tenant; }
    public function name(): string { return $this->name; }
    public function kind(): string { return $this->kind; }
    public function position(): int { return $this->position; }
    public function enabled(): bool { return $this->enabled; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Category name is required.');
        }
        $this->name = $name;
    }

    public function setPosition(int $position): void { $this->position = max(0, $position); }
    public function setEnabled(bool $enabled): void { $this->enabled = $enabled; }
}
