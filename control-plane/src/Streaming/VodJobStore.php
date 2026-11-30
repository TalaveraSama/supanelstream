<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * JSON queue for VOD jobs. One job per movie: queued, running, done or
 * failed. The worker claims a single job at a time, matching the observed
 * serial queue behaviour.
 */
final class VodJobStore
{
    public function __construct(private readonly string $directory)
    {
    }

    /**
     * @return array{id:string, stream_id:int, type:string, source:string, target:string, binary:string, status:string, pid:?int, created_at:int, started_at:?int, finished_at:?int}
     */
    public function enqueue(int $streamId, string $source, string $target, string $type = 'movie', string $binary = 'ffmpeg'): array
    {
        $jobs = $this->all();

        foreach ($jobs as $job) {
            if ($job['stream_id'] === $streamId && in_array($job['status'], ['queued', 'running'], true)) {
                return $job;
            }
        }

        $job = [
            'id' => bin2hex(random_bytes(8)),
            'stream_id' => $streamId,
            'type' => $type,
            'source' => $source,
            'target' => $target,
            'binary' => $binary,
            'status' => 'queued',
            'pid' => null,
            'created_at' => time(),
            'started_at' => null,
            'finished_at' => null,
        ];

        $jobs[] = $job;
        $this->persist($jobs);

        return $job;
    }

    /**
     * @return list<array<string, int|string|null>>
     */
    public function all(): array
    {
        if (!is_file($this->path())) {
            return [];
        }

        $contents = file_get_contents($this->path());
        $data = is_string($contents) ? json_decode($contents, true) : null;
        $jobs = is_array($data) ? $data : [];

        $filtered = [];
        foreach ($jobs as $job) {
            if (is_array($job) && isset($job['id'], $job['stream_id'])) {
                $filtered[] = $job;
            }
        }

        return $filtered;
    }

    /**
     * @return array<string, int|string|null>|null
     */
    public function running(): ?array
    {
        foreach ($this->all() as $job) {
            if ($job['status'] === 'running') {
                return $job;
            }
        }

        return null;
    }

    /**
     * Claims the oldest queued job (serial queue: only when nothing runs).
     *
     * @return array<string, int|string|null>|null
     */
    public function claim(): ?array
    {
        if ($this->running() !== null) {
            return null;
        }

        $jobs = $this->all();
        foreach ($jobs as $index => $job) {
            if ($job['status'] !== 'queued') {
                continue;
            }

            $jobs[$index]['status'] = 'running';
            $jobs[$index]['started_at'] = time();
            $this->persist($jobs);

            return $jobs[$index];
        }

        return null;
    }

    /**
     * @return array<string, int|string|null>|null
     */
    public function markRunning(string $jobId, int $pid): ?array
    {
        return $this->update($jobId, ['pid' => $pid]);
    }

    /**
     * @return array<string, int|string|null>|null
     */
    public function finish(string $jobId, string $status): ?array
    {
        return $this->update($jobId, ['status' => $status, 'finished_at' => time(), 'pid' => null]);
    }

    /**
     * @return array<string, int|string|null>|null
     */
    public function latestForStream(int $streamId): ?array
    {
        foreach (array_reverse($this->all()) as $job) {
            if ((int) $job['stream_id'] === $streamId) {
                return $job;
            }
        }

        return null;
    }

    /**
     * @param array<string, int|string|null> $patch
     *
     * @return array<string, int|string|null>|null
     */
    private function update(string $jobId, array $patch): ?array
    {
        $jobs = $this->all();
        foreach ($jobs as $index => $job) {
            if ($job['id'] === $jobId) {
                $jobs[$index] = array_merge($job, $patch);
                $this->persist($jobs);

                return $jobs[$index];
            }
        }

        return null;
    }

    /**
     * @param list<array<string, int|string|null>> $jobs
     */
    private function persist(array $jobs): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Unable to create the VOD directory.');
        }

        $temporary = $this->path() . '.tmp';
        file_put_contents($temporary, json_encode(array_values($jobs), JSON_THROW_ON_ERROR));
        rename($temporary, $this->path());
    }

    private function path(): string
    {
        return rtrim($this->directory, '/') . '/queue.json';
    }
}
