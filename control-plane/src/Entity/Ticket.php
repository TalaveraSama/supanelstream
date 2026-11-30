<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'tickets')]
#[ORM\Index(name: 'idx_tickets_tenant_status', columns: ['tenant_id', 'status'])]
class Ticket
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'author_id', nullable: false, onDelete: 'CASCADE')]
    private User $author;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'assignee_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $assignee = null;

    #[ORM\Column(type: 'string', length: 160)]
    private string $subject;

    #[ORM\Column(type: 'string', length: 20)]
    private string $status = 'open';

    #[ORM\Column(type: 'string', length: 20)]
    private string $priority = 'normal';

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Tenant $tenant, User $author, string $subject)
    {
        $subject = trim($subject);
        if ($subject === '' || mb_strlen($subject) > 160) {
            throw new \InvalidArgumentException('Subject must be between 1 and 160 characters.');
        }
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->author = $author;
        $this->subject = $subject;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function id(): Uuid { return $this->id; }
    public function tenant(): Tenant { return $this->tenant; }
    public function author(): User { return $this->author; }
    public function assignee(): ?User { return $this->assignee; }

    public function setAssignee(?User $assignee): void
    {
        $this->assignee = $assignee;
        $this->touch();
    }
    public function subject(): string { return $this->subject; }
    public function status(): string { return $this->status; }
    public function priority(): string { return $this->priority; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }
    public function updatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    public function setStatus(string $status): void
    {
        if (!in_array($status, ['open', 'pending', 'closed'], true)) {
            throw new \InvalidArgumentException('Status must be open, pending or closed.');
        }
        $this->status = $status;
        $this->touch();
    }

    public function setPriority(string $priority): void
    {
        if (!in_array($priority, ['low', 'normal', 'high', 'urgent'], true)) {
            throw new \InvalidArgumentException('Invalid priority.');
        }
        $this->priority = $priority;
        $this->touch();
    }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
