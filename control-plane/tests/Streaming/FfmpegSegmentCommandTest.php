<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\FfmpegSegmentCommand;
use PHPUnit\Framework\TestCase;

final class FfmpegSegmentCommandTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures/xui/';

    public function testCopyCommandMatchesCapturedLine(): void
    {
        $expected = $this->fixture('ffmpeg-copy.txt');
        $actual = FfmpegSegmentCommand::build([
            'binary' => '/home/xui/bin/ffmpeg_bin/4.0/ffmpeg',
            'source' => 'https://191.103.121.135/GALAXYATVCDN2/index.m3u8',
            'streamId' => 2,
            'outputDir' => '/home/xui/content/streams',
            'mode' => 'copy',
        ]);

        self::assertSame($expected, $actual);
        self::assertContains('-user_agent', $actual);
        self::assertContains('copy', $actual);
    }

    public function testTranscodeCommandMatchesCapturedLine(): void
    {
        $expected = $this->fixture('ffmpeg-transcode.txt');
        $actual = FfmpegSegmentCommand::build([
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

        self::assertSame($expected, $actual);
        self::assertNotContains('-user_agent', $actual);
        self::assertContains('libx264', $actual);
        self::assertContains('aac', $actual);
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
