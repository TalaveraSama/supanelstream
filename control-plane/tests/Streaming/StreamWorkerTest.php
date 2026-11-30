<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\ProcessRunner;
use App\Streaming\StreamSupervisor;
use App\Streaming\StreamWorker;
use PHPUnit\Framework\TestCase;

final class StreamWorkerTest extends TestCase
{
    private const OPTIONS = [
        'binary' => '/home/xui/bin/ffmpeg_bin/4.0/ffmpeg',
        'source' => 'https://origin.example.com/live.m3u8',
        'streamId' => 7,
        'outputDir' => '/home/xui/content/streams',
        'mode' => 'copy',
    ];

    public function testStaysOfflineWhileOriginIsDown(): void
    {
        $runner = $this->fakeRunner();
        $worker = new StreamWorker(new StreamSupervisor($runner));

        self::assertSame('offline', $worker->tick(self::OPTIONS, false));
        self::assertSame('offline', $worker->tick(self::OPTIONS, false));
        self::assertNull($worker->pid());
        self::assertCount(0, $runner->started);
    }

    public function testWaitsSixtySecondsAfterRecoveryBeforeRestarting(): void
    {
        $runner = $this->fakeRunner();
        $now = 1000;
        $worker = new StreamWorker(
            new StreamSupervisor($runner),
            static function () use (&$now): int {
                return $now;
            },
        );

        self::assertSame('wait', $worker->tick(self::OPTIONS, true));
        $now = 1059;
        self::assertSame('wait', $worker->tick(self::OPTIONS, true));
        self::assertCount(0, $runner->started);

        $now = 1060;
        self::assertSame('restart', $worker->tick(self::OPTIONS, true));
        self::assertSame(4242, $worker->pid());
        self::assertCount(1, $runner->started);
    }

    public function testKeepsAnAliveProcess(): void
    {
        $runner = $this->fakeRunner();
        $now = 0;
        $worker = new StreamWorker(
            new StreamSupervisor($runner),
            static function () use (&$now): int {
                return $now;
            },
        );

        $worker->tick(self::OPTIONS, true);
        $now = 60;
        $worker->tick(self::OPTIONS, true);
        self::assertSame(4242, $worker->pid());

        $runner->alive = true;
        self::assertSame('keep', $worker->tick(self::OPTIONS, true));
        self::assertSame('keep', $worker->tick(self::OPTIONS, true));
    }

    public function testStopDelegatesAndClearsPid(): void
    {
        $runner = $this->fakeRunner();
        $now = 0;
        $worker = new StreamWorker(
            new StreamSupervisor($runner),
            static function () use (&$now): int {
                return $now;
            },
        );
        $now = 100;
        $worker->tick(self::OPTIONS, true);
        $now = 160;
        $worker->tick(self::OPTIONS, true);

        $worker->stop();

        self::assertNull($worker->pid());
        self::assertSame([4242], $runner->stopped);
    }

    public function testFlappingOriginEscalatesTheRestartDelay(): void
    {
        $runner = $this->fakeRunner();
        $now = 0;
        $worker = new StreamWorker(
            new StreamSupervisor($runner),
            static function () use (&$now): int {
                return $now;
            },
        );

        // First restart at +60 s, the observed delay.
        self::assertSame('wait', $worker->tick(self::OPTIONS, true));
        $now = 60;
        self::assertSame('restart', $worker->tick(self::OPTIONS, true));
        self::assertSame(1, $worker->restartFailures());

        // The process died again quickly (source flapped up and killed ffmpeg):
        // the next attempt needs 120 s, not 60 s.
        $now = 100;
        self::assertSame('wait', $worker->tick(self::OPTIONS, true));
        $now = 160;
        self::assertSame('wait', $worker->tick(self::OPTIONS, true));
        self::assertCount(1, $runner->started);

        $now = 220;
        self::assertSame('restart', $worker->tick(self::OPTIONS, true));
        self::assertSame(2, $worker->restartFailures());
        self::assertCount(2, $runner->started);
    }

    public function testAliveProcessResetsTheBackOffAndOfflineWindow(): void
    {
        $runner = $this->fakeRunner();
        $now = 0;
        $worker = new StreamWorker(
            new StreamSupervisor($runner),
            static function () use (&$now): int {
                return $now;
            },
        );

        self::assertSame('offline', $worker->tick(self::OPTIONS, false));
        self::assertNotNull($worker->offlineSince());

        $now = 100;
        self::assertSame('wait', $worker->tick(self::OPTIONS, true));
        $now = 160;
        self::assertSame('restart', $worker->tick(self::OPTIONS, true));

        $runner->alive = true;
        self::assertSame('keep', $worker->tick(self::OPTIONS, true));
        self::assertSame(0, $worker->restartFailures());
        self::assertNull($worker->offlineSince());
    }

    private function fakeRunner(): ProcessRunner
    {
        return new class implements ProcessRunner {
            /** @var list<list<string>> */
            public array $started = [];
            /** @var list<int> */
            public array $stopped = [];
            public bool $alive = false;

            public function start(array $argv): int
            {
                $this->started[] = $argv;

                return 4242;
            }

            public function stop(int $pid): void
            {
                $this->stopped[] = $pid;
            }

            public function isAlive(int $pid): bool
            {
                return $this->alive;
            }
        };
    }
}
