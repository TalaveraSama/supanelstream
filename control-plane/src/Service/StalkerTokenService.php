<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Line;

final class StalkerTokenService
{
    public function __construct(private readonly string $secret, private readonly int $ttl = 3600)
    {
    }

    public function issue(Line $line): string
    {
        $payload = self::b64(json_encode([
            'line_id' => $line->id()->toRfc4122(),
            'mac' => $line->macAddress(),
            'exp' => time() + $this->ttl,
        ], JSON_THROW_ON_ERROR));

        return $payload . '.' . self::b64(hash_hmac('sha256', $payload, $this->secret, true));
    }

    public function verify(string $token): ?string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        if (!hash_equals(self::b64(hash_hmac('sha256', $parts[0], $this->secret, true)), $parts[1])) {
            return null;
        }
        $json = base64_decode(strtr($parts[0], '-_', '+/'), true);
        if ($json === false) {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data) || !isset($data['line_id'], $data['exp']) || (int) $data['exp'] < time()) {
            return null;
        }

        return (string) $data['line_id'];
    }

    private static function b64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
