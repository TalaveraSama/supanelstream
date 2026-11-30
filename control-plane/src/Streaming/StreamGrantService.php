<?php

declare(strict_types=1);

namespace App\Streaming;

use App\Entity\Line;
use App\Entity\Stream;
use App\Storage\S3Storage;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Issues the exact grant format expected by the Go data plane.
 *
 * The control plane never exposes origin URLs to players directly: it signs a
 * short-lived playlist grant and the data plane rewrites child URLs.
 */
final class StreamGrantService
{
    public function __construct(
        private readonly string $secret,
        private readonly string $gatewayUrl,
        private readonly int $ttl,
        private readonly S3Storage $s3,
        private readonly RequestStack $requests,
    ) {
        if (strlen($this->secret) < 16) {
            throw new \InvalidArgumentException('Stream grant secret must be at least 16 bytes');
        }
        if ($this->ttl < 30 || $this->ttl > 3600) {
            throw new \InvalidArgumentException('Stream grant TTL must be between 30 and 3600 seconds');
        }
    }

    /**
     * Public base URL of the data plane, used by the panel UI to read
     * gateway totals (bandwidth, cache, offline fallbacks).
     */
    public function gatewayUrl(): string
    {
        return $this->gatewayUrl;
    }

    /**
     * Panel-owned test player grant. It does not consume a customer line.
     *
     * @return array{url: string, expires_at: string, session_id: string}
     */
    public function issueTest(Stream $stream, ?string $source = null): array
    {
        return $this->issueForLine(
            $stream,
            '00000000-0000-0000-0000-000000000000',
            $source ?? $stream->sourceUrl(),
            true
        );
    }

    /**
     * @return array{url: string, expires_at: string, session_id: string}
     */
    public function issue(Stream $stream, Line $line, ?string $sessionId = null): array
    {
        return $this->issueSource($stream, $line, $stream->sourceUrl(), $sessionId);
    }

    /**
     * Issue a grant for an episode or another media URL owned by a stream.
     *
     * @return array{url: string, expires_at: string, session_id: string}
     */
    public function issueSource(Stream $stream, Line $line, string $source, ?string $sessionId = null): array
    {
        return $this->issueForLine($stream, $line->id()->toRfc4122(), $source, false, $sessionId);
    }

    /**
     * @return array{url: string, expires_at: string, session_id: string}
     */
    private function issueForLine(Stream $stream, string $lineId, string $source, bool $isTest, ?string $sessionId = null): array
    {
        $sessionId ??= Uuid::v7()->toRfc4122();
        $expiresAt = time() + $this->ttl;
        $mediaUrl = $this->resolveSource($source);
        $path = strtolower((string) parse_url($source, PHP_URL_PATH));
        $isHls = str_contains($path, '.m3u8');

        // Progressive MP4/TS goes straight to S3/HTTP so clients get native
        // Range support. HLS goes through the gateway for playlist rewriting,
        // segment fanout and stats.
        if (!$isHls) {
            return [
                'url' => $mediaUrl,
                'expires_at' => gmdate('c', $expiresAt),
                'session_id' => $sessionId,
            ];
        }

        $claims = [
            'stream_id' => $stream->id()->toRfc4122(),
            'line_id' => $lineId,
            'session_id' => $sessionId,
            'url' => $mediaUrl,
            'scope' => 'playlist',
            'exp' => $expiresAt,
        ];
        if ($isTest) {
            $claims['test'] = true;
        }

        $body = self::base64Url(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $signature = self::base64Url(hash_hmac('sha256', $body, $this->secret, true));
        $token = $body . '.' . $signature;

        return [
            'url' => $this->gatewayBase() . '/v1/playlists/' . $token,
            'expires_at' => gmdate('c', $expiresAt),
            'session_id' => $sessionId,
        ];
    }

    private function gatewayBase(): string
    {
        $request = $this->requests->getCurrentRequest();
        if ($request !== null) {
            return rtrim($request->getSchemeAndHttpHost(), '/');
        }

        return rtrim($this->gatewayUrl, '/');
    }

    private function resolveSource(string $source): string
    {
        if (!str_starts_with($source, 's3://')) {
            return $source;
        }

        $parts = parse_url($source);
        $key = ltrim((string) ($parts['path'] ?? ''), '/');
        if ($key === '') {
            throw new \InvalidArgumentException('Invalid s3:// source');
        }

        return $this->s3->presignGet($key, max(900, $this->ttl + 300));
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
