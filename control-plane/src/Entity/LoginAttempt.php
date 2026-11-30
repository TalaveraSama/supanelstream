<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'login_attempts')]
#[ORM\Index(name: 'idx_login_attempts_email_time', columns: ['email', 'created_at'])]
#[ORM\Index(name: 'idx_login_attempts_ip_time', columns: ['ip', 'created_at'])]
class LoginAttempt
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(type: 'string', length: 255)]
    private string $email;

    #[ORM\Column(type: 'string', length: 45, nullable: true)]
    private ?string $ip;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $email, ?string $ip)
    {
        $this->id = Uuid::v7();
        $this->email = mb_substr(strtolower(trim($email)), 0, 255);
        $this->ip = $ip !== null ? substr($ip, 0, 45) : null;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function email(): string { return $this->email; }
    public function ip(): ?string { return $this->ip; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }
}
