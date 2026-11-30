<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'notifications')]
#[ORM\Index(name: 'idx_notifications_user_read', columns: ['user_id', 'read_at'])]
class Notification
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'string', length: 40)]
    private string $type;

    #[ORM\Column(type: 'string', length: 190)]
    private string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $body;

    #[ORM\Column(name: 'read_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, User $user, string $type, string $title, ?string $body = null)
    {
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->user = $user;
        $this->type = $type;
        $this->title = mb_substr($title, 0, 190);
        $this->body = $body;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function tenant(): Tenant { return $this->tenant; }
    public function user(): User { return $this->user; }
    public function type(): string { return $this->type; }
    public function title(): string { return $this->title; }
    public function body(): ?string { return $this->body; }
    public function readAt(): ?\DateTimeImmutable { return $this->readAt; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }

    public function markRead(): void
    {
        $this->readAt ??= new \DateTimeImmutable();
    }
}
