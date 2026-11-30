<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;

/**
 * Small, original HS256 token service for the panel API.
 *
 * This is intentionally not a third-party JWT bundle: the claim set is tiny and
 * the implementation is auditable in one file. It is not used for media grants.
 */
final class JwtService
{
    public function __construct(
        private readonly string $secret,
        private readonly int $ttl = 900,
    ) {
        if (strlen($this->secret) < 32) {
            throw new \InvalidArgumentException('JWT secret must be at least 32 bytes');
        }
        if ($this->ttl < 60) {
            throw new \InvalidArgumentException('JWT TTL must be at least 60 seconds');
        }
    }

    public function issue(User $user): string
    {
        $now = time();
        $payload = [
            'sub' => $user->id()->toRfc4122(),
            'jti' => bin2hex(random_bytes(16)),
            'email' => $user->email(),
            'tenant' => $user->tenant()->id()->toRfc4122(),
            'roles' => $user->getRoles(),
            'iat' => $now,
            'exp' => $now + $this->ttl,
        ];

        $header = self::encode(['alg' => 'HS256', 'typ' => 'JWT']);
        $body = self::encode($payload);
        $signature = self::sign($header . '.' . $body);

        return $header . '.' . $body . '.' . $signature;
    }

    /**
     * @return array{sub: string, email: string, tenant: string, roles: list<string>, iat: int, exp: int}
     */
    public function verify(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new \InvalidArgumentException('Malformed token');
        }
        [$header, $body, $signature] = $parts;

        if (!hash_equals(self::sign($header . '.' . $body), $signature)) {
            throw new \InvalidArgumentException('Invalid token signature');
        }

        $headerData = json_decode(self::decode($header), true);
        if (!is_array($headerData) || ($headerData['alg'] ?? '') !== 'HS256') {
            throw new \InvalidArgumentException('Unsupported token algorithm');
        }

        $payload = json_decode(self::decode($body), true);
        if (!is_array($payload) || !isset($payload['sub'], $payload['exp'])) {
            throw new \InvalidArgumentException('Invalid token payload');
        }
        if ((int) $payload['exp'] <= time()) {
            throw new \InvalidArgumentException('Token expired');
        }

        return $payload;
    }

    public function ttl(): int
    {
        return $this->ttl;
    }

    private function sign(string $data): string
    {
        return self::encode(hash_hmac('sha256', $data, $this->secret, true));
    }

    private static function encode(array|string $value): string
    {
        $json = is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES) : $value;

        return rtrim(strtr(base64_encode((string) $json), '+/', '-_'), '=');
    }

    private static function decode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
