<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'user_groups')]
#[ORM\UniqueConstraint(name: 'uniq_user_groups_tenant_name', columns: ['tenant_id', 'name'])]
class UserGroup
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 80)]
    private string $name;

    #[ORM\Column(type: 'json')]
    private array $permissions = [];

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $name, array $permissions = [])
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('Group name is required (max 80).');
        }
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->name = $name;
        $this->setPermissions($permissions);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function tenant(): Tenant { return $this->tenant; }
    public function name(): string { return $this->name; }
    public function permissions(): array { return $this->permissions; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }

    public function rename(string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Group name is required.');
        }
        $this->name = $name;
    }

    /**
     * @param array<int,string> $permissions
     */
    public function setPermissions(array $permissions): void
    {
        $clean = [];
        foreach ($permissions as $permission) {
            if (!is_string($permission)) {
                continue;
            }
            $permission = trim($permission);
            if ($permission !== '' && preg_match('/^[a-z]+\.[a-z]+$/', $permission) === 1) {
                $clean[$permission] = true;
            }
        }
        $this->permissions = array_keys($clean);
    }
}
