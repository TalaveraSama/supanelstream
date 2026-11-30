<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'transcode_profiles')]
#[ORM\UniqueConstraint(name: 'uniq_profiles_tenant_name', columns: ['tenant_id', 'name'])]
class TranscodeProfile
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'video_codec', type: 'string', length: 40)]
    private string $videoCodec;

    #[ORM\Column(name: 'video_preset', type: 'string', length: 40, nullable: true)]
    private ?string $videoPreset = null;

    #[ORM\Column(name: 'video_crf', type: 'smallint', nullable: true)]
    private ?int $videoCrf = null;

    #[ORM\Column(name: 'video_bitrate', type: 'string', length: 20, nullable: true)]
    private ?string $videoBitrate = null;

    #[ORM\Column(name: 'audio_codec', type: 'string', length: 40)]
    private string $audioCodec;

    #[ORM\Column(name: 'audio_bitrate', type: 'string', length: 20, nullable: true)]
    private ?string $audioBitrate = null;

    #[ORM\Column(name: 'audio_channels', type: 'smallint')]
    private int $audioChannels = 2;

    #[ORM\Column(name: 'extra_args', type: 'text', nullable: true)]
    private ?string $extraArgs = null;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Tenant $tenant, string $name, string $videoCodec, string $audioCodec)
    {
        $this->id = Uuid::v7();
        $this->tenant = $tenant;
        $this->name = $name;
        $this->videoCodec = $videoCodec;
        $this->audioCodec = $audioCodec;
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

    public function name(): string
    {
        return $this->name;
    }

    public function videoCodec(): string
    {
        return $this->videoCodec;
    }

    public function videoPreset(): ?string
    {
        return $this->videoPreset;
    }

    public function videoCrf(): ?int
    {
        return $this->videoCrf;
    }

    public function videoBitrate(): ?string
    {
        return $this->videoBitrate;
    }

    public function audioCodec(): string
    {
        return $this->audioCodec;
    }

    public function audioBitrate(): ?string
    {
        return $this->audioBitrate;
    }

    public function audioChannels(): int
    {
        return $this->audioChannels;
    }

    public function extraArgs(): ?string
    {
        return $this->extraArgs;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setVideoCodec(string $codec): void
    {
        $this->videoCodec = $codec;
    }

    public function setVideoPreset(?string $preset): void
    {
        $this->videoPreset = $preset;
    }

    public function setVideoCrf(?int $crf): void
    {
        $this->videoCrf = $crf;
    }

    public function setVideoBitrate(?string $bitrate): void
    {
        $this->videoBitrate = $bitrate;
    }

    public function setAudioCodec(string $codec): void
    {
        $this->audioCodec = $codec;
    }

    public function setAudioBitrate(?string $bitrate): void
    {
        $this->audioBitrate = $bitrate;
    }

    public function setAudioChannels(int $channels): void
    {
        $this->audioChannels = $channels;
    }

    public function setExtraArgs(?string $args): void
    {
        $this->extraArgs = $args;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    /**
     * Builds the ffmpeg command arguments for this profile.
     * Returns an array of argument strings.
     */
    public function buildFfmpegArgs(string $input, string $output): array
    {
        $args = ['-y', '-i', $input];

        // Video
        $args[] = '-c:v';
        $args[] = $this->videoCodec;
        if ($this->videoPreset !== null) {
            $args[] = '-preset';
            $args[] = $this->videoPreset;
        }
        if ($this->videoCrf !== null) {
            $args[] = '-crf';
            $args[] = (string) $this->videoCrf;
        }
        if ($this->videoBitrate !== null) {
            $args[] = '-b:v';
            $args[] = $this->videoBitrate;
        }

        // Audio
        $args[] = '-c:a';
        $args[] = $this->audioCodec;
        if ($this->audioBitrate !== null) {
            $args[] = '-b:a';
            $args[] = $this->audioBitrate;
        }
        $args[] = '-ac';
        $args[] = (string) $this->audioChannels;

        // Extra args
        if ($this->extraArgs !== null && $this->extraArgs !== '') {
            $extra = preg_split('/\s+/', trim($this->extraArgs));
            $args = array_merge($args, $extra);
        }

        $args[] = $output;

        return $args;
    }
}