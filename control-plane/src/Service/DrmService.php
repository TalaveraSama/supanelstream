<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\DrmKey;

/**
 * DRM packaging helpers: CENC/Widevine MP4 encryption via mp4encrypt and
 * Widevine license request proxying. Both run on the panel host and are
 * configured per tenant through the drm module config.
 */
final class DrmService
{
    public function __construct(
        private readonly HttpJson $http,
        private readonly string $projectDir,
    ) {
    }

    /**
     * Download the source file, encrypt it with mp4encrypt and store the
     * result under var/drm (or a configured output dir).
     *
     * @param array{mp4encrypt_path?: string, output_dir?: string} $config
     * @return array{ok: bool, file?: string, error?: string}
     */
    public function protect(DrmKey $drmKey, string $sourceUrl, array $config, ?string $outputName = null): array
    {
        if (!filter_var($sourceUrl, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($sourceUrl, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return ['ok' => false, 'error' => 'source_url must be http(s).'];
        }

        $binary = trim((string) ($config['mp4encrypt_path'] ?? 'mp4encrypt'));
        $outputDir = $this->resolveOutputDir((string) ($config['output_dir'] ?? ''));
        if (!is_dir($outputDir) && !mkdir($outputDir, 0o755, true) && !is_dir($outputDir)) {
            return ['ok' => false, 'error' => 'Cannot create output directory: ' . $outputDir];
        }

        $safeName = $outputName !== null && $outputName !== ''
            ? (string) preg_replace('/[^A-Za-z0-9._-]/', '', $outputName)
            : '';
        if ($safeName === '' || !str_ends_with(strtolower($safeName), '.mp4')) {
            $safeName = sprintf('protected-%s-%d.mp4', $drmKey->kid(), time());
        }

        $tmpInput = tempnam(sys_get_temp_dir(), 'drm-src-');
        if ($tmpInput === false) {
            return ['ok' => false, 'error' => 'tempnam failed'];
        }

        try {
            $downloadError = $this->download($sourceUrl, $tmpInput);
            if ($downloadError !== null) {
                return ['ok' => false, 'error' => 'Download failed: ' . $downloadError];
            }

            $tmpOutput = $outputDir . '/' . $safeName . '.part';
            $command = sprintf(
                '%s --method cenc --key %s --property %s %s %s 2>&1',
                escapeshellarg($binary),
                escapeshellarg($drmKey->kid() . ':' . $drmKey->key()),
                escapeshellarg($drmKey->kid() . ':KID=' . $drmKey->kid()),
                escapeshellarg($tmpInput),
                escapeshellarg($tmpOutput),
            );

            exec($command, $outputLines, $exitCode);
            $stderr = trim(implode("\n", $outputLines));

            if ($exitCode !== 0) {
                return ['ok' => false, 'error' => sprintf(
                    'mp4encrypt exited with %d%s',
                    $exitCode,
                    $stderr !== '' ? ': ' . mb_substr($stderr, 0, 800) : '',
                )];
            }
            if (!is_file($tmpOutput)) {
                return ['ok' => false, 'error' => 'mp4encrypt produced no output file.'];
            }

            $finalPath = $outputDir . '/' . $safeName;
            @unlink($finalPath);
            if (!rename($tmpOutput, $finalPath)) {
                return ['ok' => false, 'error' => 'Cannot move encrypted file into place.'];
            }

            return ['ok' => true, 'file' => $safeName];
        } finally {
            @unlink($tmpInput);
            @unlink($outputDir . '/' . $safeName . '.part');
        }
    }

    /**
     * Forward a raw license request to the configured upstream license server.
     *
     * @param array{license_url?: string, license_headers?: array<string, string>} $config
     * @return array{ok: bool, status?: int, body?: string, error?: string}
     */
    public function licenseProxy(array $config, string $body): array
    {
        $url = trim((string) ($config['license_url'] ?? ''));
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return ['ok' => false, 'error' => 'license_url is not configured.'];
        }

        $headers = [];
        $configHeaders = $config['license_headers'] ?? [];
        if (is_array($configHeaders)) {
            foreach ($configHeaders as $name => $value) {
                $headers[] = $name . ': ' . $value;
            }
        }

        $result = $this->http->postRaw($url, $body, $headers);
        if ($result['error'] !== null) {
            return ['ok' => false, 'error' => $result['error']];
        }

        return ['ok' => true, 'status' => $result['status'], 'body' => $result['raw']];
    }

    /**
     * @return array{ok: bool, path?: string, error?: string}
     */
    public function filePath(array $config, string $file): array
    {
        $safe = (string) preg_replace('/[^A-Za-z0-9._-]/', '', $file);
        if ($safe === '' || str_contains($safe, '..')) {
            return ['ok' => false, 'error' => 'Invalid file name.'];
        }

        $outputDir = $this->resolveOutputDir((string) ($config['output_dir'] ?? ''));
        $path = $outputDir . '/' . $safe;
        if (!is_file($path)) {
            return ['ok' => false, 'error' => 'File not found.'];
        }

        return ['ok' => true, 'path' => $path];
    }

    private function resolveOutputDir(string $configured): string
    {
        if ($configured !== '' && ($configured[0] === '/' || preg_match('#^[A-Za-z]:[\\\\/]#', $configured) === 1)) {
            return rtrim($configured, '/');
        }

        $base = $this->projectDir . '/var/drm';
        if ($configured !== '') {
            return $base . '/' . trim($configured, '/');
        }

        return $base;
    }

    private function download(string $url, string $destination): ?string
    {
        $ch = curl_init();
        if ($ch === false) {
            return 'curl_init failed';
        }

        $fh = fopen($destination, 'wb');
        if ($fh === false) {
            curl_close($ch);

            return 'cannot open ' . $destination;
        }

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FILE => $fh,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_MAXREDIRS => 5,
        ]);

        $ok = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        fclose($fh);

        if ($ok === false) {
            @unlink($destination);

            return $error !== '' ? $error : 'transfer failed';
        }
        if ($status < 200 || $status >= 300) {
            @unlink($destination);

            return sprintf('HTTP %d', $status);
        }

        return null;
    }
}
