<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\ProcessRunner;
use App\Streaming\VodJobStore;
use App\Streaming\VodWorker;
use PHPUnit\Framework\TestCase;

final class VodWorkerTest extends TestCase
{
    public function testStartsTheOldestQueuedJobWithTheFastStartMp4Command(): void
    {
        [$store, $runner, $worker] = $this->worker();
        $store->enqueue(4, 'https://origin.example.com/movie.mkv', $this->directory() . '/4.mp4', 'movie', '/usr/bin/ffmpeg');

        $summary = $worker->tick();

        self::assertCount(1, $runner->started);
        self::assertSame([
            '/usr/bin/ffmpeg',
            '-y',
            '-nostdin',
            '-hide_banner',
            '-loglevel',
            'warning',
            '-fflags',
            '+genpts',
            '-i',
            'https://origin.example.com/movie.mkv',
            '-map',
            '0',
            '-c',
            'copy',
            '-movflags',
            '+faststart',
            $this->directory() . '/4.mp4',
        ], $runner->started[0]);
        self::assertSame(4242, $store->running()['pid']);
        self::assertNotNull($summary['started']);
    }

    public function testCompletesTheRunningJobWhenTheTargetExists(): void
    {
        [$store, $runner, $worker] = $this->worker();
        $job = $store->enqueue(4, 'https://origin.example.com/movie.mkv', $this->directory() . '/4.mp4');
        self::assertNotNull($store->claim());
        $store->markRunning((string) $job['id'], 4242);
        file_put_contents($this->directory() . '/4.mp4', 'mp4-bytes');
        $runner->alive = false;

        $summary = $worker->tick();

        self::assertSame([(string) $job['id']], $summary['completed']);
        self::assertSame('done', $store->latestForStream(4)['status']);
    }

    public function testFailsTheRunningJobWhenTheTargetIsMissing(): void
    {
        [$store, $runner, $worker] = $this->worker();
        $job = $store->enqueue(4, 'https://origin.example.com/movie.mkv', $this->directory() . '/missing.mp4');
        self::assertNotNull($store->claim());
        $store->markRunning((string) $job['id'], 4242);
        $runner->alive = false;

        $summary = $worker->tick();

        self::assertSame([(string) $job['id']], $summary['failed']);
        self::assertSame('failed', $store->latestForStream(4)['status']);
    }

    public function testKeepsAProcessThatIsStillAlive(): void
    {
        [$store, $runner, $worker] = $this->worker();
        $job = $store->enqueue(4, 'https://origin.example.com/movie.mkv', $this->directory() . '/4.mp4');
        $store->markRunning((string) $job['id'], 4242);
        $runner->alive = true;

        $summary = $worker->tick();

        self::assertSame((string) $job['id'], $summary['running']);
        self::assertSame('running', $store->latestForStream(4)['status']);
        self::assertCount(0, $summary['completed']);
    }

    public function testIdleTickDoesNothing(): void
    {
        [$store, $runner, $worker] = $this->worker();

        $summary = $worker->tick();

        self::assertNull($summary['started']);
        self::assertCount(0, $runner->started);
        self::assertNull($store->running());
    }

    /**
     * @return array{VodJobStore, object, VodWorker}
     */
    private function worker(): array
    {
        $store = new VodJobStore($this->directory());
        $runner = new class implements ProcessRunner {
            /** @var list<list<string>> */
            public array $started = [];
            public bool $alive = false;

            public function start(array $argv): int
            {
                $this->started[] = $argv;

                return 4242;
            }

            public function stop(int $pid): void
            {
            }

            public function isAlive(int $pid): bool
            {
                return $this->alive;
            }
        };

        return [$store, $runner, new VodWorker($store, $runner)];
    }

    private ?string $directory = null;

    private function directory(): string
    {
        return $this->directory ??= sys_get_temp_dir() . '/fpc-vodworker-test-' . bin2hex(random_bytes(5));
    }
}
