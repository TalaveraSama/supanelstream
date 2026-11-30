<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Connects the origin probe with the stream worker: one tick asks the origin
 * and applies the captured restart policy.
 */
final class StreamReconciler
{
    public function __construct(
        private readonly StreamWorker $worker,
        private readonly SourceProbe $probe,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return 'keep'|'offline'|'wait'|'restart'
     */
    public function tick(array $options): string
    {
        return $this->worker->tick($options, $this->probe->isAvailable((string) $options['source']));
    }
}
