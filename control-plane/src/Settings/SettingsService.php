<?php

declare(strict_types=1);

namespace App\Settings;

use App\Entity\Setting;
use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Tenant settings with optional at-rest encryption for secrets such as the
 * TMDB API key. APP_SECRET is the encryption root.
 */
final class SettingsService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly string $appSecret,
    ) {
    }

    public function get(Tenant $tenant, string $key, ?string $default = null): ?string
    {
        $setting = $this->em->getRepository(Setting::class)->findOneBy(['tenant' => $tenant, 'key' => $key]);
        if ($setting === null) {
            $env = $_ENV['TMDB_API_KEY'] ?? $_SERVER['TMDB_API_KEY'] ?? getenv('TMDB_API_KEY');

            return $key === 'tmdb_api_key' ? (is_string($env) && $env !== '' ? $env : $default) : $default;
        }

        $value = $setting->value();
        if ($value === null) {
            return null;
        }

        return $setting->encrypted() ? $this->decrypt($value) : $value;
    }

    public function set(Tenant $tenant, string $key, ?string $value, bool $secret = false): void
    {
        $setting = $this->em->getRepository(Setting::class)->findOneBy(['tenant' => $tenant, 'key' => $key]);
        $stored = $value === null || $value === '' ? null : ($secret ? $this->encrypt($value) : $value);

        if ($setting === null) {
            $this->em->persist(new Setting($tenant, $key, $stored, $secret));
        } else {
            $setting->setValue($stored);
        }
    }

    /**
     * @return list<string>
     */
    public function roots(Tenant $tenant): array
    {
        $raw = (string) $this->get($tenant, 'library_roots', '');
        $lines = preg_split('/[\r\n,]+/', $raw) ?: [];

        return array_values(array_filter(array_map('trim', $lines), static fn (string $line): bool => $line !== ''));
    }

    public function encrypt(string $plain): string
    {
        $key = hash('sha256', $this->appSecret, true);
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = sodium_crypto_secretbox($plain, $nonce, $key);

            return 's1:' . base64_encode($nonce . $cipher);
        }

        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

        return 'o1:' . base64_encode($iv . $tag . $cipher);
    }

    private function decrypt(string $stored): string
    {
        $key = hash('sha256', $this->appSecret, true);
        if (str_starts_with($stored, 's1:')) {
            $raw = base64_decode(substr($stored, 3), true) ?: '';
            $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $plain = sodium_crypto_secretbox_open($cipher, $nonce, $key);

            return $plain === false ? '' : $plain;
        }
        if (str_starts_with($stored, 'o1:')) {
            $raw = base64_decode(substr($stored, 3), true) ?: '';
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $cipher = substr($raw, 28);
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);

            return $plain === false ? '' : $plain;
        }

        return '';
    }
}
