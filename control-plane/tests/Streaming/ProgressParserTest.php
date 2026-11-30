<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\ProgressParser;
use PHPUnit\Framework\TestCase;

final class ProgressParserTest extends TestCase
{
    public function testParsesTheProgressTextEmittedByFfmpeg(): void
    {
        $text = <<<'TEXT'
            frame=540
            fps=25.01
            bitrate=1817.5kbits/s
            total_size=5404272
            out_time_us=21600000
            out_time_ms=21600000
            out_time=00:00:21.600000
            dup_frames=0
            drop_frames=0
            speed=1.01x
            progress=continue
            TEXT;

        $parsed = ProgressParser::parse($text);

        self::assertSame(540, $parsed['frame']);
        self::assertSame(25.01, $parsed['fps']);
        self::assertSame('1817.5kbits/s', $parsed['bitrate']);
        self::assertSame(5404272, $parsed['total_size']);
        self::assertSame(21600000, $parsed['out_time_us']);
        self::assertSame('00:00:21.600000', $parsed['out_time']);
        self::assertSame('1.01x', $parsed['speed']);
        self::assertSame('continue', $parsed['progress']);
    }

    public function testIgnoresEmptyAndMalformedLines(): void
    {
        $parsed = ProgressParser::parse("frame=12\n\njunkline\n=\nprogress=end\n");

        self::assertSame(12, $parsed['frame']);
        self::assertSame('end', $parsed['progress']);
        self::assertArrayNotHasKey('junkline', $parsed);
    }

    public function testEmptyTextYieldsEmptyArray(): void
    {
        self::assertSame([], ProgressParser::parse(''));
    }
}
