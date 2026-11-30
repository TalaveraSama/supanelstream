<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'recordings')]
#[ORM\Index(name: 'idx_recordings_status_start', columns: ['status', 'starts_at'])]
class Recording
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\ManyToOne(targetEntity: Stream::class)]
    #[ORM\JoinColumn(name: 'stream_id', nullable: false, onDelete: 'CASCADE')]
    private Stream $stream;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'requested_by', nullable: true, onDelete: 'SET NULL')]
    private ?User $requestedBy;

    #[ORM\Column(name: 'starts_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column(name: 'duration_seconds', type: 'integer')]
    private int $durationSeconds;

    #[ORM\Column(type: 'string', length: 20)]
    private string $status = 'scheduled';

    #[ORM\Column(name: 'output_path', type: 'string', length: 255, nullable: true)]
    private ?string $outputPath = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $error = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, Stream $stream, ?User $requestedBy, \DateTimeImmutable $startsAt, int $durationSeconds)
    {
        if ($durationSeconds < 5 || $durationSeconds > 3600) {
            throw new \InvalidArgumentException('duration_seconds must be between 5 and 3600.');
        }
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->stream = $stream;
        $this->requestedBy = $requestedBy;
        $this->startsAt = $startsAt;
        $this->durationSeconds = $durationSeconds;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function tenant(): Tenant { return $this->tenant; }
    public function stream(): Stream { return $this->stream; }
    public function requestedBy(): ?User { return $this->requestedBy; }
    public function startsAt(): \DateTimeImmutable { return $this->startsAt; }
    public function durationSeconds(): int { return $this->durationSeconds; }
    public function status(): string { return $this->status; }
    public function outputPath(): ?string { return $this->outputPath; }
    public function error(): ?string { return $this->error; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }

    public function markRunning(): void { $this->status = 'running'; }
    public function markCompleted(string $path): void { $this->status = 'completed'; $this->outputPath = $path; }
    public function markFailed(string $error): void { $this->status = 'failed'; $this->error = mb_substr($error, 0, 1000); }
    public function cancel(): void { $this->status = 'cancelled'; }
}
