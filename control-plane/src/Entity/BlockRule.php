<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'block_rules')]
#[ORM\Index(name: 'idx_block_rules_type_enabled', columns: ['type', 'enabled'])]
class BlockRule
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(type: 'string', length: 8)]
    private string $type;

    #[ORM\Column(type: 'string', length: 255)]
    private string $value;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $reason;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $type, string $value, ?string $reason = null)
    {
        if (!in_array($type, ['ip', 'ua', 'country', 'asn', 'isp'], true)) {
            throw new \InvalidArgumentException('Type must be ip, ua, country, asn or isp.');
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 255) {
            throw new \InvalidArgumentException('Value must be between 1 and 255 characters.');
        }
        $this->id = Uuid::v7();
        $this->type = $type;
        $this->value = $value;
        $this->reason = $reason !== null ? mb_substr(trim($reason), 0, 255) : null;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function type(): string { return $this->type; }
    public function value(): string { return $this->value; }
    public function reason(): ?string { return $this->reason; }
    public function enabled(): bool { return $this->enabled; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }
}
