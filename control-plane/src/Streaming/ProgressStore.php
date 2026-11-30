<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Keeps one JSON progress file per stream under a content directory,
 * mirroring the observed layout `<dir>/<id>_.progress` used by the engine.
 */
final class ProgressStore
{
    public function __construct(private readonly string $directory)
    {
    }

    /**
     * @param array<string, int|float|string|null> $payload
     */
    public function write(int $streamId, array $payload): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Unable to create the progress directory.');
        }

        $payload += ['updated_at' => time()];
        $payload['stream_id'] = $streamId;

        $temporary = $this->path($streamId) . '.tmp';
        file_put_contents($temporary, json_encode($payload, JSON_THROW_ON_ERROR));
        rename($temporary, $this->path($streamId));
    }

    /**
     * @return array<string, int|string|null>|null
     */
    public function read(int $streamId): ?array
    {
        $path = $this->path($streamId);
        if (!is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);
        $data = is_string($contents) ? json_decode($contents, true) : null;

        return is_array($data) ? $data : null;
    }

    public function forget(int $streamId): void
    {
        $path = $this->path($streamId);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function path(int $streamId): string
    {
        return rtrim($this->directory, '/') . '/' . $streamId . '_.progress';
    }
}
