<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Client for the Cesbo Astra HTTP API (POST /control/ + GET /api/*).
 *
 * @phpstan-type Server array{name: string, url: string, user: string, pass: string}
 */
final class AstraClient
{
    public function __construct(private readonly HttpJson $http)
    {
    }

    /**
     * @param Server $server
     * @param array<string, mixed> $command e.g. ['cmd' => 'version']
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function control(array $server, array $command): array
    {
        $result = $this->http->request(
            'POST',
            rtrim($server['url'], '/') . '/control/',
            $command,
            [],
            [$server['user'], $server['pass']],
        );

        if ($result['error'] !== null) {
            return ['ok' => false, 'status' => $result['status'], 'reply' => null, 'error' => $result['error']];
        }
        if ($result['status'] === 401 || $result['status'] === 403) {
            return ['ok' => false, 'status' => $result['status'], 'reply' => $result['json'], 'error' => 'Authentication failed.'];
        }
        if ($result['status'] < 200 || $result['status'] >= 300) {
            return ['ok' => false, 'status' => $result['status'], 'reply' => $result['json'], 'error' => sprintf('HTTP %d', $result['status'])];
        }

        $reply = $result['json'];
        $error = null;
        if (is_array($reply)) {
            foreach ($reply as $value) {
                if ($value === 'er') {
                    $error = is_string($reply['error'] ?? null) ? $reply['error'] : 'Astra returned an error';
                    break;
                }
            }
        }

        return ['ok' => $error === null, 'status' => $result['status'], 'reply' => $reply, 'error' => $error];
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function version(array $server): array
    {
        return $this->control($server, ['cmd' => 'version']);
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function systemStatus(array $server): array
    {
        $result = $this->http->request(
            'GET',
            rtrim($server['url'], '/') . '/api/system-status?t=0',
            null,
            [],
            [$server['user'], $server['pass']],
        );

        if ($result['error'] !== null || $result['status'] < 200 || $result['status'] >= 300) {
            return [
                'ok' => false,
                'status' => $result['status'],
                'reply' => $result['json'],
                'error' => $result['error'] ?? sprintf('HTTP %d', $result['status']),
            ];
        }

        return ['ok' => true, 'status' => $result['status'], 'reply' => $result['json'], 'error' => null];
    }

    /**
     * Stream info list. Normalized to a list of ['id' => ..., ...] entries.
     *
     * @param Server $server
     * @return array{ok: bool, error: string|null, streams: list<array<string, mixed>>}
     */
    public function streams(array $server): array
    {
        $result = $this->http->request(
            'GET',
            rtrim($server['url'], '/') . '/api/stream-info',
            null,
            [],
            [$server['user'], $server['pass']],
        );

        if ($result['error'] !== null || $result['status'] < 200 || $result['status'] >= 300) {
            return ['ok' => false, 'error' => $result['error'] ?? sprintf('HTTP %d', $result['status']), 'streams' => []];
        }

        $reply = $result['json'];
        $streams = [];
        if (is_array($reply)) {
            foreach ($reply as $key => $value) {
                if (!is_array($value)) {
                    continue;
                }
                if (!array_key_exists('id', $value)) {
                    $value['id'] = (string) $key;
                }
                $streams[] = $value;
            }
        }

        return ['ok' => true, 'error' => null, 'streams' => $streams];
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function restartStream(array $server, string $streamId): array
    {
        return $this->control($server, ['cmd' => 'restart-stream', 'id' => $streamId]);
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function toggleStream(array $server, string $streamId): array
    {
        return $this->control($server, ['cmd' => 'toggle-stream', 'id' => $streamId]);
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function restartServer(array $server): array
    {
        return $this->control($server, ['cmd' => 'restart']);
    }
}
