<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'episodes')]
#[ORM\UniqueConstraint(name: 'uniq_episodes_number', columns: ['stream_id', 'season_num', 'episode_num'])]
class Episode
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

    #[ORM\Column(name: 'season_num', type: 'smallint')]
    private int $seasonNum;

    #[ORM\Column(name: 'episode_num', type: 'smallint')]
    private int $episodeNum;

    #[ORM\Column(type: 'string', length: 255)]
    private string $title;

    #[ORM\Column(name: 'source_url', type: 'text')]
    private string $sourceUrl;

    #[ORM\Column(type: 'integer')]
    private int $duration = 0;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, Stream $stream, int $seasonNum, int $episodeNum, string $title, string $sourceUrl)
    {
        if ($seasonNum < 1 || $episodeNum < 1) {
            throw new \InvalidArgumentException('Season and episode must be >= 1');
        }
        if (!Stream::isSupportedSource($sourceUrl)) {
            throw new \InvalidArgumentException('Source must be http(s) or s3');
        }

        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->stream = $stream;
        $this->seasonNum = $seasonNum;
        $this->episodeNum = $episodeNum;
        $this->title = $title;
        $this->sourceUrl = $sourceUrl;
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

    public function stream(): Stream
    {
        return $this->stream;
    }

    public function seasonNum(): int
    {
        return $this->seasonNum;
    }

    public function episodeNum(): int
    {
        return $this->episodeNum;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function sourceUrl(): string
    {
        return $this->sourceUrl;
    }

    public function duration(): int
    {
        return $this->duration;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setDuration(int $duration): void
    {
        $this->duration = max(0, $duration);
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function setSourceUrl(string $sourceUrl): void
    {
        if (!Stream::isSupportedSource($sourceUrl)) {
            throw new \InvalidArgumentException('Source must be http(s) or s3');
        }
        $this->sourceUrl = $sourceUrl;
    }
}
