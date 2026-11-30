<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Reconciles one stream over time using the behaviour captured from XUI.one:
 * an alive process is kept, a dead process is not restarted while the origin
 * is unavailable, a restart is attempted 60 seconds after recovery, and
 * repeated failed restarts escalate the delay (back-off) up to the cap.
 */
final class StreamWorker
{
    private ?int $pid = null;

    private ?int $recoveredAt = null;

    private ?int $offlineSince = null;

    private int $restartFailures = 0;

    /** @var \Closure(): int */
    private \Closure $now;

    /**
     * @param \Closure(): int|null $now
     */
    public function __construct(
        private readonly StreamSupervisor $supervisor,
        ?\Closure $now = null,
    ) {
        $this->now = $now ?? static fn (): int => time();
    }

    public function pid(): ?int
    {
        return $this->pid;
    }

    public function restartFailures(): int
    {
        return $this->restartFailures;
    }

    public function offlineSince(): ?int
    {
        return $this->offlineSince;
    }

    /**
     * @return array{pid:?int,recoveredAt:?int,offlineSince:?int,restartFailures:int}
     */
    public function state(): array
    {
        return [
            'pid' => $this->pid,
            'recoveredAt' => $this->recoveredAt,
            'offlineSince' => $this->offlineSince,
            'restartFailures' => $this->restartFailures,
        ];
    }

    public function restore(?int $pid, ?int $recoveredAt, int $restartFailures = 0, ?int $offlineSince = null): void
    {
        $this->pid = $pid;
        $this->recoveredAt = $recoveredAt;
        $this->restartFailures = max(0, $restartFailures);
        $this->offlineSince = $offlineSince;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return 'keep'|'offline'|'wait'|'restart'
     */
    public function tick(array $options, bool $sourceAvailable): string
    {
        $alive = $this->pid !== null && $this->supervisor->isAlive($this->pid);

        if ($alive) {
            $this->recoveredAt = null;
            $this->offlineSince = null;
            $this->restartFailures = 0;

            return 'keep';
        }

        if (!$sourceAvailable) {
            $this->pid = null;
            $this->recoveredAt = null;
            $this->offlineSince ??= ($this->now)();

            return 'offline';
        }

        $now = ($this->now)();
        $this->offlineSince = null;
        $this->recoveredAt ??= $now;

        $decision = $this->supervisor->decide(true, false, $now - $this->recoveredAt, $this->restartFailures);
        if ($decision === 'restart') {
            $this->pid = $this->supervisor->start($options);
            $this->restartFailures++;
            $this->recoveredAt = null;
        }

        return $decision;
    }

    public function stop(): void
    {
        if ($this->pid !== null) {
            $this->supervisor->stop($this->pid);
        }
        $this->pid = null;
        $this->recoveredAt = null;
        $this->offlineSince = null;
    }
}
