<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'invoices')]
class Invoice
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'reseller_id', nullable: false, onDelete: 'CASCADE')]
    private User $reseller;

    #[ORM\ManyToOne(targetEntity: Plan::class)]
    #[ORM\JoinColumn(name: 'plan_id', nullable: true, onDelete: 'SET NULL')]
    private ?Plan $plan;

    #[ORM\Column(name: 'amount_cents', type: 'integer')]
    private int $amountCents;

    #[ORM\Column(name: 'tax_cents', type: 'integer', options: ['default' => 0])]
    private int $taxCents = 0;

    #[ORM\Column(type: 'string', length: 16)]
    private string $status = 'draft';

    #[ORM\Column(name: 'due_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $dueAt;

    #[ORM\Column(name: 'paid_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(name: 'payment_ref', type: 'string', length: 190, nullable: true)]
    private ?string $paymentRef = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, User $reseller, ?Plan $plan, int $amountCents, \DateTimeImmutable $dueAt, int $taxCents = 0)
    {
        if ($amountCents < 0 || $taxCents < 0) {
            throw new \InvalidArgumentException('Amounts must be >= 0');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->reseller = $reseller;
        $this->plan = $plan;
        $this->amountCents = $amountCents;
        $this->taxCents = $taxCents;
        $this->dueAt = $dueAt;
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

    public function reseller(): User
    {
        return $this->reseller;
    }

    public function plan(): ?Plan
    {
        return $this->plan;
    }

    public function amountCents(): int
    {
        return $this->amountCents;
    }

    public function taxCents(): int
    {
        return $this->taxCents;
    }

    public function totalCents(): int
    {
        return $this->amountCents + $this->taxCents;
    }

    public function status(): string
    {
        return $this->status;
    }

    public function dueAt(): \DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function paidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function paymentRef(): ?string
    {
        return $this->paymentRef;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function markPaid(): void
    {
        if ($this->status === 'paid') {
            return;
        }
        $this->status = 'paid';
        $this->paidAt = new \DateTimeImmutable();
    }

    public function markPaidWithRef(?string $reference): void
    {
        $this->markPaid();
        if ($reference !== null && $reference !== '') {
            $this->paymentRef = mb_substr($reference, 0, 190);
        }
    }

    public function markRefunded(): void
    {
        if ($this->status !== 'paid') {
            throw new \InvalidArgumentException('Only paid invoices can be refunded.');
        }
        $this->status = 'refunded';
    }
}
