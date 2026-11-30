<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Builds a signed release manifest: version, PHP, environment and checksums
 * for composer files, migrations and the version file. It does not download or
 * apply updates; it is the verifiable channel used by deploy tooling.
 */
final class ReleaseService
{
    public function __construct(
        private readonly string $projectDir,
        private readonly ?string $secret = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        $migrations = glob($this->projectDir . '/migrations/*.php') ?: [];
        sort($migrations);
        $migrationHash = hash_init('sha256');
        foreach ($migrations as $file) {
            hash_update($migrationHash, hash_file('sha256', $file) . ':' . basename($file) . "\n");
        }

        return [
            'version' => $this->version(),
            'php' => PHP_VERSION,
            'environment' => $_SERVER['APP_ENV'] ?? 'prod',
            'migrations' => count($migrations),
            'checksums' => [
                'composer.lock' => $this->hash($this->projectDir . '/composer.lock'),
                'composer.json' => $this->hash($this->projectDir . '/composer.json'),
                'migrations' => hash_final($migrationHash),
                'version' => hash('sha256', $this->version()),
            ],
            'built_at' => gmdate('c'),
        ];
    }

    /**
     * @return array{manifest:array<string,mixed>,signature:string}
     */
    public function signed(): array
    {
        $manifest = $this->manifest();

        return ['manifest' => $manifest, 'signature' => $this->sign($manifest)];
    }

    /**
     * @param array<string, mixed> $manifest
     */
    public function sign(array $manifest): string
    {
        if (($this->secret ?? '') === '') {
            return '';
        }

        return hash_hmac('sha256', $this->canonical($manifest), (string) $this->secret);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function verify(array $payload): bool
    {
        if (!isset($payload['manifest'], $payload['signature']) || !is_array($payload['manifest'])) {
            return false;
        }

        return ($this->secret ?? '') !== '' && hash_equals($this->sign($payload['manifest']), (string) $payload['signature']);
    }

    public function version(): string
    {
        $file = $this->projectDir . '/VERSION';
        if (is_file($file)) {
            $version = trim((string) file_get_contents($file));
            if ($version !== '') {
                return $version;
            }
        }

        return 'dev';
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function canonical(array $manifest): string
    {
        return json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function hash(string $file): string
    {
        return is_file($file) ? (string) hash_file('sha256', $file) : '';
    }
}
