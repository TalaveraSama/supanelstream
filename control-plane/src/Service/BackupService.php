<?php

declare(strict_types=1);

namespace App\Service;

final class BackupService
{
    public function __construct(
        private readonly string $databaseUrl,
        private readonly string $backupDir,
    ) {
    }

    /**
     * @return array{name:string,size:int,created_at:string}
     */
    public function create(): array
    {
        if (!is_dir($this->backupDir) && !mkdir($this->backupDir, 0770, true) && !is_dir($this->backupDir)) {
            throw new \RuntimeException('Cannot create backup directory.');
        }

        $name = 'fpc-' . gmdate('Ymd-His') . '.dump';
        $path = $this->backupDir . '/' . $name;
        $parts = parse_url($this->databaseUrl);
        if ($parts === false || !isset($parts['host'], $parts['path'])) {
            throw new \RuntimeException('Invalid DATABASE_URL.');
        }

        $command = 'PGPASSWORD=' . escapeshellarg(rawurldecode($parts['pass'] ?? ''))
            . ' /usr/bin/pg_dump --format=custom --no-owner --no-privileges'
            . ' --host=' . escapeshellarg($parts['host'])
            . ' --port=' . escapeshellarg((string) ($parts['port'] ?? 5432))
            . ' --username=' . escapeshellarg(rawurldecode($parts['user'] ?? ''))
            . ' --dbname=' . escapeshellarg(ltrim($parts['path'], '/'))
            . ' --file=' . escapeshellarg($path) . ' 2>&1';
        $output = [];
        $code = 0;
        exec($command, $output, $code);
        if ($code !== 0) {
            @unlink($path);
            throw new \RuntimeException('pg_dump failed: ' . implode(' ', $output));
        }

        return ['name' => $name, 'size' => (int) filesize($path), 'created_at' => gmdate('c')];
    }

    /**
     * @return list<array{name:string,size:int,created_at:string}>
     */
    public function list(): array
    {
        if (!is_dir($this->backupDir)) {
            return [];
        }
        $files = glob($this->backupDir . '/*.dump') ?: [];
        usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        return array_map(static fn (string $path): array => [
            'name' => basename($path),
            'size' => (int) filesize($path),
            'created_at' => gmdate('c', (int) filemtime($path)),
        ], $files);
    }

    public function path(string $name): ?string
    {
        if (!preg_match('/^fpc-[0-9]{8}-[0-9]{6}\.dump$/', $name)) {
            return null;
        }
        $path = $this->backupDir . '/' . $name;

        return is_file($path) ? $path : null;
    }

    public function version(): string
    {
        $file = dirname($this->backupDir) . '/version.txt';
        if (is_file($file)) {
            $version = trim((string) file_get_contents($file));
            if ($version !== '') {
                return $version;
            }
        }

        return 'dev';
    }

    /**
     * @return array{ok:bool,entries:int,error:?string}
     */
    public function verify(string $name): array
    {
        $path = $this->path($name);
        if ($path === null) {
            return ['ok' => false, 'entries' => 0, 'error' => 'Backup not found.'];
        }

        $output = [];
        $code = 0;
        exec('/usr/bin/pg_restore --list ' . escapeshellarg($path) . ' 2>&1', $output, $code);
        if ($code !== 0) {
            return ['ok' => false, 'entries' => 0, 'error' => implode(' ', array_slice($output, 0, 3))];
        }
        $entries = count(array_filter($output, static fn (string $line): bool => trim($line) !== '' && !str_starts_with(trim($line), ';')));

        return ['ok' => $entries > 0, 'entries' => $entries, 'error' => null];
    }
}
