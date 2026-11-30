<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Runs ffprobe against a stream source and returns the codec map, reproducing
 * the XUI One "Map" tab (video/audio rows + suggested "-map 0:N" selection).
 *
 * Error codes: 1 = ffprobe not available on this host, 2 = probe failed.
 */
final class MapProbeService
{
    private const TIMEOUT_SECONDS = 15;

    /**
     * @return array{streams: list<array<string, mixed>>, default_map: string}
     *
     * @throws \RuntimeException with code 1 (unavailable) or 2 (failed)
     */
    public function probe(string $sourceUrl): array
    {
        $binary = getenv('FFPROBE_BINARY');
        $binary = is_string($binary) && $binary !== '' ? $binary : 'ffprobe';

        $command = [$binary, '-v', 'error', '-show_streams', '-of', 'json', $sourceUrl];
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $pipes = [];
        $process = @proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('ffprobe is not available on this host.', 1);
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $deadline = time() + self::TIMEOUT_SECONDS;
        while (true) {
            $status = proc_get_status($process);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            if (!$status['running']) {
                break;
            }
            if (time() >= $deadline) {
                proc_terminate($process, 9);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($process);
                throw new \RuntimeException('ffprobe timed out after ' . self::TIMEOUT_SECONDS . ' s.', 2);
            }
            usleep(50_000);
        }

        $exitCode = proc_close($process);
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        if ($exitCode !== 0 || trim($stdout) === '') {
            $detail = trim($stderr) !== '' ? trim($stderr) : 'ffprobe exited with code ' . $exitCode;
            throw new \RuntimeException(mb_substr('Probe failed: ' . $detail, 0, 500), 2);
        }

        $decoded = json_decode($stdout, true);
        $streams = is_array($decoded) && isset($decoded['streams']) && is_array($decoded['streams'])
            ? $decoded['streams']
            : [];
        if ($streams === []) {
            throw new \RuntimeException('Probe failed: no streams found in the source.', 2);
        }

        $rows = [];
        $videoIndex = null;
        $audioIndex = null;
        foreach ($streams as $index => $info) {
            if (!is_array($info)) {
                continue;
            }
            $type = (string) ($info['codec_type'] ?? 'unknown');
            if ($videoIndex === null && $type === 'video') {
                $videoIndex = (int) ($info['index'] ?? $index);
            }
            if ($audioIndex === null && $type === 'audio') {
                $audioIndex = (int) ($info['index'] ?? $index);
            }
            $rows[] = [
                'index' => (int) ($info['index'] ?? $index),
                'type' => $type,
                'codec_name' => (string) ($info['codec_name'] ?? ''),
                'profile' => isset($info['profile']) ? (string) $info['profile'] : null,
                'width' => isset($info['width']) ? (int) $info['width'] : null,
                'height' => isset($info['height']) ? (int) $info['height'] : null,
                'pix_fmt' => isset($info['pix_fmt']) ? (string) $info['pix_fmt'] : null,
                'r_frame_rate' => isset($info['r_frame_rate']) ? (string) $info['r_frame_rate'] : null,
                'channels' => isset($info['channels']) ? (int) $info['channels'] : null,
                'sample_rate' => isset($info['sample_rate']) ? (string) $info['sample_rate'] : null,
                'sample_fmt' => isset($info['sample_fmt']) ? (string) $info['sample_fmt'] : null,
                'bit_rate' => isset($info['bit_rate']) ? (int) $info['bit_rate'] : null,
            ];
        }

        $map = [];
        if ($videoIndex !== null) {
            $map[] = '-map 0:' . $videoIndex;
        }
        if ($audioIndex !== null) {
            $map[] = '-map 0:' . $audioIndex;
        }

        return [
            'streams' => $rows,
            'default_map' => implode(' ', $map),
        ];
    }
}
