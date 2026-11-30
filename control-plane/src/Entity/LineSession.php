<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'line_sessions')]
#[ORM\Index(name: 'idx_line_sessions_expiry', columns: ['line_id', 'expires_at'])]
class LineSession
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(name: 'line_id', type: 'string', length: 36)]
    private string $lineId;

    #[ORM\Column(name: 'session_id', type: 'string', length: 36, unique: true)]
    private string $sessionId;

    #[ORM\Column(name: 'stream_id', type: 'string', length: 36, nullable: true)]
    private ?string $streamId;

    #[ORM\Column(type: 'string', length: 45, nullable: true)]
    private ?string $ip;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $expiresAt;

    public function __construct(
        Line $line,
        string $sessionId,
        ?string $streamId,
        ?string $ip,
        \DateTimeImmutable $expiresAt,
    ) {
        $this->id = Uuid::v7();
        $this->lineId = $line->id()->toRfc4122();
        $this->sessionId = $sessionId;
        $this->streamId = $streamId;
        $this->ip = $ip;
        $this->createdAt = new \DateTimeImmutable();
        $this->expiresAt = $expiresAt;
    }

    public function id(): Uuid { return $this->id; }
    public function lineId(): string { return $this->lineId; }
    public function sessionId(): string { return $this->sessionId; }
    public function streamId(): ?string { return $this->streamId; }
    public function ip(): ?string { return $this->ip; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }
    public function expiresAt(): \DateTimeImmutable { return $this->expiresAt; }

    public function extend(int $seconds): void
    {
        $this->expiresAt = (new \DateTimeImmutable())->modify('+' . $seconds . ' seconds');
    }
}
