<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(name: 'uniq_users_email', columns: ['email'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 180)]
    private string $email;

    #[ORM\Column(name: 'password_hash', type: 'string', length: 255)]
    private string $passwordHash;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'totp_secret', type: 'string', length: 64, nullable: true)]
    private ?string $totpSecret = null;

    #[ORM\Column(name: 'totp_enabled', type: 'boolean', options: ['default' => false])]
    private bool $totpEnabled = false;

    #[ORM\Column(name: 'credit_cents', type: 'integer', options: ['default' => 0])]
    private int $creditCents = 0;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToMany(targetEntity: UserGroup::class)]
    #[ORM\JoinTable(name: 'user_group_members')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'group_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $groups;

    public function __construct(Tenant $tenant, string $email, string $passwordHash, array $roles = [])
    {
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->email = mb_strtolower(trim($email));
        $this->passwordHash = $passwordHash;
        $this->roles = array_values(array_unique($roles));
        $this->groups = new ArrayCollection();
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

    public function email(): string
    {
        return $this->email;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(string $passwordHash): void
    {
        $this->passwordHash = $passwordHash;
    }

    public function eraseCredentials(): void
    {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function disable(): void
    {
        $this->enabled = false;
    }

    public function enable(): void
    {
        $this->enabled = true;
    }

    public function totpSecret(): ?string
    {
        return $this->totpSecret;
    }

    public function totpEnabled(): bool
    {
        return $this->totpEnabled;
    }

    public function setTotpSecret(?string $secret): void
    {
        $this->totpSecret = $secret;
    }

    public function setTotpEnabled(bool $enabled): void
    {
        $this->totpEnabled = $enabled;
    }

    /**
     * @return list<UserGroup>
     */
    public function groups(): array
    {
        return $this->groups->toArray();
    }

    public function addGroup(UserGroup $group): void
    {
        if (!$this->groups->contains($group)) {
            $this->groups->add($group);
        }
    }

    public function removeGroup(UserGroup $group): void
    {
        $this->groups->removeElement($group);
    }

    public function creditCents(): int
    {
        return $this->creditCents;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreditCents(int $cents): void
    {
        $this->creditCents = max(0, $cents);
    }

    public function addCredit(int $cents): void
    {
        if ($cents <= 0) {
            throw new \InvalidArgumentException('Credit must be positive');
        }
        $this->creditCents += $cents;
    }

    public function debitCredit(int $cents): void
    {
        if ($cents <= 0) {
            throw new \InvalidArgumentException('Debit must be positive');
        }
        if ($this->creditCents < $cents) {
            throw new \InvalidArgumentException('Insufficient credit');
        }
        $this->creditCents -= $cents;
    }
}
