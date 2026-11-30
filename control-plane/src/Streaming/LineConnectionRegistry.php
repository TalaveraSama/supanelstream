<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Tracks live sessions per line with the behaviour observed on XUI.one:
 * only max_connections sessions are registered; an extra request is not
 * registered here, but the caller may still serve it.
 */
final class LineConnectionRegistry
{
    /** @var array<string, list<array{id:string,ip:string,startedAt:int,endedAt:?int}>> */
    private array $sessions = [];

    public function register(string $lineId, string $sessionId, string $ip, int $maxConnections, int $now): bool
    {
        if (count($this->active($lineId)) >= $maxConnections) {
            return false;
        }

        $this->sessions[$lineId][] = [
            'id' => $sessionId,
            'ip' => $ip,
            'startedAt' => $now,
            'endedAt' => null,
        ];

        return true;
    }

    /**
     * @return list<array{id:string,ip:string,startedAt:int,endedAt:?int}>
     */
    public function active(string $lineId): array
    {
        return array_values(array_filter(
            $this->sessions[$lineId] ?? [],
            static fn (array $session): bool => $session['endedAt'] === null,
        ));
    }

    public function close(string $lineId, string $sessionId, int $now): void
    {
        foreach ($this->sessions[$lineId] ?? [] as $index => $session) {
            if ($session['id'] === $sessionId && $session['endedAt'] === null) {
                $this->sessions[$lineId][$index]['endedAt'] = $now;
            }
        }
    }

    public function countActive(string $lineId): int
    {
        return count($this->active($lineId));
    }
}
