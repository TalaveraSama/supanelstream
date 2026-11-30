<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\HttpSourceProbe;
use App\Streaming\ProcessRunner;
use App\Streaming\SourceProbe;
use App\Streaming\StreamReconciler;
use App\Streaming\StreamSupervisor;
use App\Streaming\StreamWorker;
use PHPUnit\Framework\TestCase;

final class StreamReconcilerTest extends TestCase
{
    private const OPTIONS = [
        'binary' => 'ffmpeg',
        'source' => 'https://origin.example.com/live.m3u8',
        'streamId' => 9,
        'outputDir' => '/tmp/streams',
        'mode' => 'copy',
    ];

    public function testGoesOfflineWhileProbeFails(): void
    {
        $probe = $this->probe(false);
        $runner = $this->runner();
        $reconciler = new StreamReconciler(new StreamWorker(new StreamSupervisor($runner)), $probe);

        self::assertSame('offline', $reconciler->tick(self::OPTIONS));
        self::assertCount(0, $runner->started);
    }

    public function testRestartsAfterRecoveryWindow(): void
    {
        $probe = $this->probe(true);
        $runner = $this->runner();
        $now = 0;
        $worker = new StreamWorker(
            new StreamSupervisor($runner),
            static function () use (&$now): int {
                return $now;
            },
        );
        $reconciler = new StreamReconciler($worker, $probe);

        self::assertSame('wait', $reconciler->tick(self::OPTIONS));
        $now = 60;
        self::assertSame('restart', $reconciler->tick(self::OPTIONS));
        self::assertCount(1, $runner->started);
    }

    public function testRejectsNonHttpSources(): void
    {
        $probe = new HttpSourceProbe();

        self::assertFalse($probe->isAvailable('s3://bucket/key.m3u8'));
        self::assertFalse($probe->isAvailable('file:///tmp/a.m3u8'));
    }

    private function probe(bool $available): SourceProbe
    {
        return new class($available) implements SourceProbe {
            public function __construct(private bool $available)
            {
            }

            public function isAvailable(string $url): bool
            {
                return $this->available;
            }
        };
    }

    private function runner(): ProcessRunner
    {
        return new class implements ProcessRunner {
            /** @var list<list<string>> */
            public array $started = [];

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
                return false;
            }
        };
    }
}
