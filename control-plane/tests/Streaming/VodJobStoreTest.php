<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\VodJobStore;
use PHPUnit\Framework\TestCase;

final class VodJobStoreTest extends TestCase
{
    public function testEnqueueCreatesAQueuedMovieJob(): void
    {
        $store = $this->store();

        $job = $store->enqueue(4, 'https://origin.example.com/movie.mkv', $this->directory() . '/4.mp4');

        self::assertSame('queued', $job['status']);
        self::assertSame('movie', $job['type']);
        self::assertSame(4, $job['stream_id']);
        self::assertNull($job['pid']);
        self::assertCount(1, $store->all());
    }

    public function testEnqueueIsIdempotentForActiveJobs(): void
    {
        $store = $this->store();
        $first = $store->enqueue(4, 'https://origin.example.com/movie.mkv', $this->directory() . '/4.mp4');
        $second = $store->enqueue(4, 'https://origin.example.com/movie.mkv', $this->directory() . '/4.mp4');

        self::assertSame($first['id'], $second['id']);
        self::assertCount(1, $store->all());
    }

    public function testClaimIsSerial(): void
    {
        $store = $this->store();
        $store->enqueue(4, 'https://origin.example.com/a.mkv', $this->directory() . '/4.mp4');
        $store->enqueue(5, 'https://origin.example.com/b.mkv', $this->directory() . '/5.mp4');

        $claimed = $store->claim();
        self::assertNotNull($claimed);
        self::assertSame('running', $claimed['status']);
        self::assertSame(4, $claimed['stream_id']);

        // One job at a time: while one runs, nothing else is claimed.
        self::assertNull($store->claim());
    }

    public function testFinishMarksTheJobDoneAndFreesTheQueue(): void
    {
        $store = $this->store();
        $job = $store->enqueue(4, 'https://origin.example.com/a.mkv', $this->directory() . '/4.mp4');
        self::assertNotNull($store->claim());
        $store->markRunning((string) $job['id'], 4242);
        self::assertSame(4242, $store->running()['pid']);

        $finished = $store->finish((string) $job['id'], 'done');

        self::assertSame('done', $finished['status']);
        self::assertNotNull($finished['finished_at']);
        self::assertNull($store->running());

        $next = $store->enqueue(4, 'https://origin.example.com/a2.mkv', $this->directory() . '/4.mp4');
        self::assertNotSame($job['id'], $next['id']);
        self::assertSame('queued', $next['status']);
    }

    public function testLatestForStreamReturnsTheMostRecentJob(): void
    {
        $store = $this->store();
        $job = $store->enqueue(4, 'https://origin.example.com/a.mkv', $this->directory() . '/4.mp4');
        $store->finish((string) $job['id'], 'done');
        $second = $store->enqueue(4, 'https://origin.example.com/b.mkv', $this->directory() . '/4.mp4');

        self::assertSame($second['id'], $store->latestForStream(4)['id']);
        self::assertNull($store->latestForStream(99));
    }

    private function store(): VodJobStore
    {
        return new VodJobStore($this->directory());
    }

    private function directory(): string
    {
        return sys_get_temp_dir() . '/fpc-vod-test-' . bin2hex(random_bytes(5));
    }
}
