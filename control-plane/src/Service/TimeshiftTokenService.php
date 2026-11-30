<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Stream;

/**
 * Short-lived signed tokens for archive playlist delivery. The token only
 * grants read access to one stream's timeshift directory.
 */
final class TimeshiftTokenService
{
    public function __construct(
        private readonly string $secret,
        private readonly int $ttl = 3600,
    ) {
    }

    public function issue(Stream $stream): string
    {
        $payload = self::base64Url(json_encode([
            'stream_id' => $stream->id()->toRfc4122(),
            'exp' => time() + $this->ttl,
        ], JSON_THROW_ON_ERROR));

        return $payload . '.' . self::base64Url(hash_hmac('sha256', $payload, $this->secret, true));
    }

    public function verify(string $token): ?string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        $expected = self::base64Url(hash_hmac('sha256', $parts[0], $this->secret, true));
        if (!hash_equals($expected, $parts[1])) {
            return null;
        }
        $json = base64_decode(strtr($parts[0], '-_', '+/'), true);
        if ($json === false) {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['stream_id'], $data['exp']) || (int) $data['exp'] < time()) {
            return null;
        }

        return (string) $data['stream_id'];
    }

    private static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
