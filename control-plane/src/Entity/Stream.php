<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'streams')]
#[ORM\Index(name: 'idx_streams_tenant', columns: ['tenant_id'])]
#[ORM\UniqueConstraint(name: 'uniq_streams_tenant_xtream', columns: ['tenant_id', 'xtream_id'])]
class Stream
{
    public const KINDS = ['live', 'movie', 'series'];

    /** Whitelisted keys of the XUI "Advanced" options bag. */
    public const OPTION_KEYS = [
        'generate_pts',
        'native_frames',
        'stream_all_codecs',
        'allow_recording',
        'direct_source',
        'direct_stream',
        'restart_on_fps_drop',
        'fps_threshold',
        'custom_channel_sid',
        'probesize',
        'minute_delay',
        'epg_language',
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(name: 'xtream_id', type: 'integer', options: ['default' => 0])]
    private int $xtreamId;

    #[ORM\ManyToOne(targetEntity: Tenant::class)]
    #[ORM\JoinColumn(name: 'tenant_id', nullable: false, onDelete: 'CASCADE')]
    private Tenant $tenant;

    #[ORM\Column(type: 'string', length: 255)]
    private string $name;

    #[ORM\Column(type: 'string', length: 16)]
    private string $kind;

    #[ORM\Column(name: 'source_url', type: 'text')]
    private string $sourceUrl;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(name: 'cover_url', type: 'text', nullable: true)]
    private ?string $coverUrl = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $year = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $duration = null;

    #[ORM\Column(type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'transcode_profile', type: 'text', nullable: true)]
    private ?string $transcodeProfile = null;

    #[ORM\ManyToOne(targetEntity: Category::class)]
    #[ORM\JoinColumn(name: 'category_id', nullable: true, onDelete: 'SET NULL')]
    private ?Category $category = null;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $position = 0;

    #[ORM\Column(name: 'timeshift_enabled', type: 'boolean', options: ['default' => false])]
    private bool $timeshiftEnabled = false;

    #[ORM\Column(name: 'timeshift_hours', type: 'smallint', options: ['default' => 2])]
    private int $timeshiftHours = 2;

    #[ORM\Column(name: 'ingest_key', type: 'string', length: 64, nullable: true, unique: true)]
    private ?string $ingestKey = null;

    #[ORM\Column(name: 'subtitle_url', type: 'text', nullable: true)]
    private ?string $subtitleUrl = null;

    #[ORM\Column(name: 'subtitle_language', type: 'string', length: 8, options: ['default' => 'es'])]
    private string $subtitleLanguage = 'es';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(name: 'user_agent', type: 'string', length: 255, nullable: true)]
    private ?string $userAgent = null;

    #[ORM\Column(name: 'http_proxy', type: 'text', nullable: true)]
    private ?string $httpProxy = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $cookie = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $headers = null;

    /** XUI "Custom map": only -map tokens, e.g. "-map 0:0 -map 0:1". */
    #[ORM\Column(name: 'custom_map', type: 'text', nullable: true)]
    private ?string $customMap = null;

    /** XUI "Auto-Restart": local time HH:MM at which the stream restarts daily. */
    #[ORM\Column(name: 'auto_restart_at', type: 'string', length: 5, nullable: true)]
    private ?string $autoRestartAt = null;

    #[ORM\Column(name: 'rtmp_push_url', type: 'text', nullable: true)]
    private ?string $rtmpPushUrl = null;

    #[ORM\Column(name: 'epg_offset_minutes', type: 'smallint', options: ['default' => 0])]
    private int $epgOffsetMinutes = 0;

    /** XUI "Advanced" tab flags (parity settings + numeric thresholds). */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $options = null;

    /**
     * Streaming nodes this stream runs on (XUI One "Streaming servers").
     *
     * @var Collection<int, Server>
     */
    #[ORM\ManyToMany(targetEntity: Server::class)]
    #[ORM\JoinTable(
        name: 'stream_servers',
        joinColumns: [new ORM\JoinColumn(name: 'stream_id', referencedColumnName: 'id', onDelete: 'CASCADE')],
        inverseJoinColumns: [new ORM\JoinColumn(name: 'server_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    )]
    private Collection $servers;

    public function __construct(Tenant $tenant, string $name, string $kind, string $sourceUrl)
    {
        if (!in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Unsupported stream kind');
        }
        if (!self::isSupportedSource($sourceUrl)) {
            throw new \InvalidArgumentException('Source must be http(s) or s3');
        }

        $this->id = Uuid::v7();
        $this->xtreamId = random_int(1, 2_000_000_000);
        $this->tenant = $tenant;
        $this->name = $name;
        $this->kind = $kind;
        $this->sourceUrl = $sourceUrl;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->servers = new ArrayCollection();
    }

    public static function isHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    public static function isSupportedSource(string $url): bool
    {
        return self::isHttpUrl($url) || str_starts_with($url, 's3://');
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function xtreamId(): int
    {
        return $this->xtreamId;
    }

    public function setXtreamId(int $xtreamId): void
    {
        $this->xtreamId = $xtreamId;
    }

    public function tenant(): Tenant
    {
        return $this->tenant;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function sourceUrl(): string
    {
        return $this->sourceUrl;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
        $this->touch();
    }

    public function changeSource(string $sourceUrl): void
    {
        if (!self::isSupportedSource($sourceUrl)) {
            throw new \InvalidArgumentException('Source must be http(s) or s3');
        }

        $this->sourceUrl = $sourceUrl;
        $this->touch();
    }

    public function setMetadata(?string $description, ?string $coverUrl, ?int $year, ?int $duration): void
    {
        $this->description = $description;
        $this->coverUrl = $coverUrl;
        $this->year = $year;
        $this->duration = $duration;
        $this->touch();
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function coverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function year(): ?int
    {
        return $this->year;
    }

    public function duration(): ?int
    {
        return $this->duration;
    }

    public function transcodeProfile(): ?string
    {
        return $this->transcodeProfile;
    }

    public function setTranscodeProfile(?string $profile): void
    {
        $this->transcodeProfile = $profile;
        $this->touch();
    }

    public function category(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): void
    {
        if ($category !== null && $category->kind() !== $this->kind) {
            throw new \InvalidArgumentException('Category kind must match the stream kind.');
        }
        $this->category = $category;
        $this->touch();
    }

    public function position(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): void
    {
        $this->position = max(0, $position);
        $this->touch();
    }

    public function timeshiftEnabled(): bool
    {
        return $this->timeshiftEnabled;
    }

    public function timeshiftHours(): int
    {
        return $this->timeshiftHours;
    }

    public function setTimeshift(bool $enabled, int $hours = 2): void
    {
        if ($hours < 1 || $hours > 24) {
            throw new \InvalidArgumentException('Timeshift hours must be between 1 and 24.');
        }
        $this->timeshiftEnabled = $enabled;
        $this->timeshiftHours = $hours;
        $this->touch();
    }

    public function ingestKey(): ?string
    {
        return $this->ingestKey;
    }

    public function ensureIngestKey(): string
    {
        if ($this->ingestKey === null) {
            $this->ingestKey = bin2hex(random_bytes(16));
            $this->touch();
        }

        return $this->ingestKey;
    }

    public function subtitleUrl(): ?string
    {
        return $this->subtitleUrl;
    }

    public function subtitleLanguage(): string
    {
        return $this->subtitleLanguage;
    }

    public function setSubtitle(?string $url, string $language = 'es'): void
    {
        if ($url !== null && $url !== '' && !self::isHttpUrl($url)) {
            throw new \InvalidArgumentException('Subtitle URL must be http(s).');
        }
        if (!preg_match('/^[A-Za-z]{2,8}$/', $language)) {
            throw new \InvalidArgumentException('Subtitle language must be an ISO code.');
        }
        $this->subtitleUrl = $url !== '' ? $url : null;
        $this->subtitleLanguage = $language;
        $this->touch();
    }

    public function disable(): void
    {
        $this->enabled = false;
        $this->touch();
    }

    public function enable(): void
    {
        $this->enabled = true;
        $this->touch();
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $this->notes = $notes !== null && $notes !== '' ? mb_substr($notes, 0, 4000) : null;
        $this->touch();
    }

    public function userAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): void
    {
        if ($userAgent !== null && mb_strlen($userAgent) > 255) {
            throw new \InvalidArgumentException('User agent must be at most 255 characters.');
        }
        $this->userAgent = $userAgent !== '' ? $userAgent : null;
        $this->touch();
    }

    public function httpProxy(): ?string
    {
        return $this->httpProxy;
    }

    public function setHttpProxy(?string $proxy): void
    {
        if ($proxy !== null && $proxy !== '' && !in_array(strtolower((string) parse_url($proxy, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            throw new \InvalidArgumentException('HTTP proxy must be an http(s) URL.');
        }
        $this->httpProxy = $proxy !== '' ? $proxy : null;
        $this->touch();
    }

    public function cookie(): ?string
    {
        return $this->cookie;
    }

    public function setCookie(?string $cookie): void
    {
        if ($cookie !== null && mb_strlen($cookie) > 2000) {
            throw new \InvalidArgumentException('Cookie must be at most 2000 characters.');
        }
        $this->cookie = $cookie !== '' ? $cookie : null;
        $this->touch();
    }

    public function headers(): ?string
    {
        return $this->headers;
    }

    public function setHeaders(?string $headers): void
    {
        if ($headers !== null && mb_strlen($headers) > 4000) {
            throw new \InvalidArgumentException('Headers must be at most 4000 characters.');
        }
        $this->headers = $headers !== '' ? $headers : null;
        $this->touch();
    }

    public function customMap(): ?string
    {
        return $this->customMap;
    }

    public function setCustomMap(?string $map): void
    {
        if ($map !== null && $map !== '' && preg_match('/^\s*(-map\s+\S+\s*)+$/', $map) !== 1) {
            throw new \InvalidArgumentException('Custom map may only contain -map tokens (e.g. "-map 0:0 -map 0:1").');
        }
        $normalized = $map !== null ? preg_replace('/\s+/', ' ', $map) : null;
        $this->customMap = $normalized !== null && trim($normalized) !== '' ? trim($normalized) : null;
        $this->touch();
    }

    public function autoRestartAt(): ?string
    {
        return $this->autoRestartAt;
    }

    public function setAutoRestartAt(?string $time): void
    {
        if ($time !== null && $time !== '' && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            throw new \InvalidArgumentException('Auto-restart must be a HH:MM time.');
        }
        $this->autoRestartAt = $time !== '' ? $time : null;
        $this->touch();
    }

    public function rtmpPushUrl(): ?string
    {
        return $this->rtmpPushUrl;
    }

    public function setRtmpPushUrl(?string $url): void
    {
        if ($url !== null && $url !== '' && !in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['rtmp', 'rtmps'], true)) {
            throw new \InvalidArgumentException('RTMP push URL must use rtmp:// or rtmps://.');
        }
        $this->rtmpPushUrl = $url !== '' ? $url : null;
        $this->touch();
    }

    public function epgOffsetMinutes(): int
    {
        return $this->epgOffsetMinutes;
    }

    public function setEpgOffsetMinutes(int $offset): void
    {
        if ($offset < -1440 || $offset > 1440) {
            throw new \InvalidArgumentException('EPG offset must be between -1440 and 1440 minutes.');
        }
        $this->epgOffsetMinutes = $offset;
        $this->touch();
    }

    /** @return array<string, mixed> */
    public function options(): array
    {
        return $this->options ?? [];
    }

    /**
     * Replace the Advanced options bag (unknown keys are dropped).
     *
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options): void
    {
        $clean = [];
        foreach ($options as $key => $value) {
            if (!is_string($key) || !in_array($key, self::OPTION_KEYS, true)) {
                continue;
            }
            if (is_bool($value) || is_string($value) || is_int($value) || is_float($value) || $value === null) {
                $clean[$key] = $value;
            }
        }
        $this->options = $clean === [] ? null : $clean;
        $this->touch();
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }

    /** @return Collection<int, Server> */
    public function servers(): Collection
    {
        return $this->servers;
    }

    /**
     * Replace the streaming-server assignment (XUI: edit stream → Streaming servers).
     *
     * @param list<Server> $servers
     */
    public function assignServers(array $servers): void
    {
        $this->servers->clear();
        foreach ($servers as $server) {
            if (!$this->servers->contains($server)) {
                $this->servers->add($server);
            }
        }
        $this->touch();
    }

    /** @return list<string> */
    public function serverIds(): array
    {
        $ids = [];
        foreach ($this->servers as $server) {
            $ids[] = $server->id()->toRfc4122();
        }

        return $ids;
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
