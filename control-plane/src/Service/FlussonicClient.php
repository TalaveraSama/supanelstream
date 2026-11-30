<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Client for the Flussonic media server HTTP API.
 * Modern endpoints live under /streamer/api/v3, legacy ones under
 * /flussonic/api — both are used with graceful fallbacks.
 *
 * @phpstan-type Server array{name: string, url: string, user: string, pass: string}
 */
final class FlussonicClient
{
    public function __construct(private readonly HttpJson $http)
    {
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function get(array $server, string $path): array
    {
        return $this->http->request(
            'GET',
            rtrim($server['url'], '/') . $path,
            null,
            [],
            [$server['user'], $server['pass']],
        ) + ['ok' => false];
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function post(array $server, string $path): array
    {
        $result = $this->http->request(
            'POST',
            rtrim($server['url'], '/') . $path,
            [],
            [],
            [$server['user'], $server['pass']],
        );

        return $this->normalize($result);
    }

    /**
     * Server liveness probe (falls back to the legacy media endpoint).
     *
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function liveness(array $server): array
    {
        $result = $this->get($server, '/streamer/api/v3/monitoring/liveness');
        $normalized = $this->normalize($result);
        if ($normalized['ok']) {
            return $normalized;
        }

        // Older builds: /flussonic/api/media answers when the server is up.
        $fallback = $this->normalize($this->get($server, '/flussonic/api/media'));
        if ($fallback['ok']) {
            return ['ok' => true, 'status' => $fallback['status'], 'reply' => ['legacy' => true], 'error' => null];
        }

        return $normalized;
    }

    /**
     * Stream list normalized to ['name' => ..., ...] entries.
     *
     * @param Server $server
     * @return array{ok: bool, error: string|null, streams: list<array<string, mixed>>}
     */
    public function streams(array $server): array
    {
        $result = $this->normalize($this->get($server, '/streamer/api/v3/streams?limit=1000'));
        $reply = $result['reply'];

        if ($result['ok'] && is_array($reply)) {
            $list = [];
            $raw = $reply['streams'] ?? $reply;
            if (is_array($raw)) {
                foreach ($raw as $entry) {
                    if (is_array($entry)) {
                        $list[] = $entry;
                    }
                }
            }

            return ['ok' => true, 'error' => null, 'streams' => $list];
        }

        // Legacy fallback: /flussonic/api/media returns [{entry, value}, ...]
        $legacy = $this->normalize($this->get($server, '/flussonic/api/media'));
        if (!$legacy['ok'] || !is_array($legacy['reply'])) {
            return ['ok' => false, 'error' => $result['error'] ?? 'Flussonic API unreachable.', 'streams' => []];
        }

        $list = [];
        foreach ($legacy['reply'] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $value = is_array($entry['value'] ?? null) ? $entry['value'] : [];
            if (isset($entry['entry']) && $entry['entry'] !== 'stream') {
                continue;
            }
            $list[] = $value;
        }

        return ['ok' => true, 'error' => null, 'streams' => $list];
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function restartStream(array $server, string $name): array
    {
        return $this->normalize($this->post($server, '/flussonic/api/stream_restart/' . rawurlencode($name)));
    }

    /**
     * @param Server $server
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    public function reload(array $server): array
    {
        return $this->normalize($this->post($server, '/flussonic/api/reload'));
    }

    /**
     * @param Server $server
     * @return array{ok: bool, error: string|null, sessions: list<array<string, mixed>>}
     */
    public function sessions(array $server, string $name): array
    {
        $result = $this->normalize($this->get($server, '/flussonic/api/sessions?name=' . rawurlencode($name)));
        if (!$result['ok'] || !is_array($result['reply'])) {
            return ['ok' => false, 'error' => $result['error'] ?? 'Unreachable.', 'sessions' => []];
        }

        $sessions = array_is_list($result['reply']) ? $result['reply'] : array_values($result['reply']);

        return ['ok' => true, 'error' => null, 'sessions' => $sessions];
    }

    /**
     * @param array{status: int, json: mixed, raw: string, error: string|null} $result
     * @return array{ok: bool, status: int, reply: mixed, error: string|null}
     */
    private function normalize(array $result): array
    {
        if ($result['error'] !== null) {
            return ['ok' => false, 'status' => $result['status'], 'reply' => null, 'error' => $result['error']];
        }
        if ($result['status'] === 401 || $result['status'] === 403) {
            return ['ok' => false, 'status' => $result['status'], 'reply' => $result['json'], 'error' => 'Authentication failed.'];
        }
        if ($result['status'] < 200 || $result['status'] >= 300) {
            return ['ok' => false, 'status' => $result['status'], 'reply' => $result['json'], 'error' => sprintf('HTTP %d', $result['status'])];
        }

        return ['ok' => true, 'status' => $result['status'], 'reply' => $result['json'] ?? $result['raw'], 'error' => null];
    }
}
