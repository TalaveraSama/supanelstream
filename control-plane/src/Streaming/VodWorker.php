<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Processes the VOD queue one tick at a time, serially:
 * a running job is completed when its process exits and the target file
 * exists, failed otherwise; then the next queued movie is started.
 */
final class VodWorker
{
    public function __construct(
        private readonly VodJobStore $store,
        private readonly ProcessRunner $runner,
    ) {
    }

    /**
     * @return array{started:?string, completed:list<string>, failed:list<string>, running:?string}
     */
    public function tick(): array
    {
        $summary = ['started' => null, 'completed' => [], 'failed' => [], 'running' => null];

        $running = $this->store->running();
        if ($running !== null) {
            $pid = isset($running['pid']) && is_numeric($running['pid']) ? (int) $running['pid'] : 0;
            $target = (string) $running['target'];

            if ($pid > 0 && $this->runner->isAlive($pid)) {
                $summary['running'] = (string) $running['id'];

                return $summary;
            }

            if (is_file($target) && filesize($target) > 0) {
                $this->store->finish((string) $running['id'], 'done');
                $summary['completed'][] = (string) $running['id'];
            } else {
                $this->store->finish((string) $running['id'], 'failed');
                $summary['failed'][] = (string) $running['id'];
            }
        }

        $job = $this->store->claim();
        if ($job === null) {
            return $summary;
        }

        $pid = $this->runner->start(VodCommand::build([
            'binary' => is_string($job['binary'] ?? null) && $job['binary'] !== '' ? $job['binary'] : 'ffmpeg',
            'source' => (string) $job['source'],
            'target' => (string) $job['target'],
        ]));
        $this->store->markRunning((string) $job['id'], $pid);

        $summary['started'] = (string) $job['id'];
        $summary['running'] = (string) $job['id'];

        return $summary;
    }
}
