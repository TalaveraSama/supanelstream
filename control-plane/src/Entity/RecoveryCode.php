<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'recovery_codes')]
#[ORM\Index(name: 'idx_recovery_codes_user', columns: ['user_id', 'used_at'])]
class RecoveryCode
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'code_hash', type: 'string', length: 255)]
    private string $codeHash;

    #[ORM\Column(name: 'used_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $usedAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $codeHash)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->codeHash = $codeHash;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function user(): User { return $this->user; }
    public function codeHash(): string { return $this->codeHash; }
    public function usedAt(): ?\DateTimeImmutable { return $this->usedAt; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }

    public function markUsed(): void
    {
        $this->usedAt = new \DateTimeImmutable();
    }
}
