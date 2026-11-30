<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\ProcessRunner;
use App\Streaming\StreamSupervisor;
use PHPUnit\Framework\TestCase;

final class StreamSupervisorTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/xui/';

    public function testStartUsesTheCapturedCopyCommand(): void
    {
        $runner = $this->fakeRunner();
        $supervisor = new StreamSupervisor($runner);

        $pid = $supervisor->start([
            'binary' => '/home/xui/bin/ffmpeg_bin/4.0/ffmpeg',
            'source' => 'https://191.103.121.135/GALAXYATVCDN2/index.m3u8',
            'streamId' => 2,
            'outputDir' => '/home/xui/content/streams',
            'mode' => 'copy',
        ]);

        self::assertSame(4242, $pid);
        self::assertCount(1, $runner->started);
        self::assertSame($this->fixture('ffmpeg-copy.txt'), $runner->started[0]);
    }

    public function testStartUsesTheCapturedTranscodeCommand(): void
    {
        $runner = $this->fakeRunner();
        $supervisor = new StreamSupervisor($runner);

        $supervisor->start([
            'binary' => '/home/xui/bin/ffmpeg_bin/4.0/ffmpeg',
            'source' => 'https://191.103.121.135/GALAXYATVCDN2/index.m3u8',
            'streamId' => 3,
            'outputDir' => '/home/xui/content/streams',
            'mode' => 'transcode',
            'videoCodec' => 'libx264',
            'audioCodec' => 'aac',
            'videoBitrate' => '800k',
            'audioBitrate' => '128k',
            'preset' => 'veryfast',
        ]);

        self::assertSame($this->fixture('ffmpeg-transcode.txt'), $runner->started[0]);
    }

    public function testStopAndAliveDelegateToTheRunner(): void
    {
        $runner = $this->fakeRunner();
        $supervisor = new StreamSupervisor($runner);

        $supervisor->stop(77);
        $supervisor->isAlive(77);

        self::assertSame([77], $runner->stopped);
        self::assertSame([77], $runner->checked);
    }

    public function testRestartPolicyMatchesObservedOutage(): void
    {
        $supervisor = new StreamSupervisor($this->fakeRunner());

        self::assertSame('keep', $supervisor->decide(true, true, 0));
        self::assertSame('offline', $supervisor->decide(false, false, 0));
        self::assertSame('wait', $supervisor->decide(true, false, 30));
        self::assertSame('restart', $supervisor->decide(true, false, 60));
        self::assertSame('restart', $supervisor->decide(true, false, 90));
    }

    public function testBackoffEscalatesAfterRepeatedFailedRestarts(): void
    {
        $supervisor = new StreamSupervisor($this->fakeRunner());

        self::assertSame(60, StreamSupervisor::backoffDelay(0));
        self::assertSame(120, StreamSupervisor::backoffDelay(1));
        self::assertSame(240, StreamSupervisor::backoffDelay(2));
        self::assertSame(480, StreamSupervisor::backoffDelay(3));
        self::assertSame(900, StreamSupervisor::backoffDelay(4));
        self::assertSame(900, StreamSupervisor::backoffDelay(9));

        // First failure: still the observed 60 s delay.
        self::assertSame('wait', $supervisor->decide(true, false, 90, 1));
        self::assertSame('restart', $supervisor->decide(true, false, 120, 1));

        // A flapping origin beyond the 150 s escalation window still waits
        // for the escalated delay instead of hammering every minute.
        self::assertSame('wait', $supervisor->decide(true, false, 150, 2));
        self::assertSame('restart', $supervisor->decide(true, false, 240, 2));
    }

    private function fakeRunner(): ProcessRunner
    {
        return new class implements ProcessRunner {
            /** @var list<list<string>> */
            public array $started = [];
            /** @var list<int> */
            public array $stopped = [];
            /** @var list<int> */
            public array $checked = [];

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
                $this->checked[] = $pid;

                return true;
            }
        };
    }

    /**
     * @return list<string>
     */
    private function fixture(string $name): array
    {
        $contents = file_get_contents(self::FIXTURES . $name);
        self::assertIsString($contents, $name);
        $tokens = preg_split('/\s+/', trim($contents));
        self::assertIsArray($tokens);

        return array_values($tokens);
    }
}
