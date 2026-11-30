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

    public function testEditorOptionsExtendTheCommand(): void
    {
        $args = FfmpegSegmentCommand::build([
            'binary' => 'ffmpeg',
            'source' => 'https://origin.example.com/live.m3u8',
            'streamId' => 7,
            'outputDir' => '/tmp/streams',
            'mode' => 'copy',
            'userAgent' => 'VLC/3.0',
            'headers' => "Referer: https://origin.example.com/",
            'cookie' => 'session=abc',
            'httpProxy' => 'http://proxy.example.com:3128',
            'probesize' => 256000,
            'customMap' => '-map 0:0 -map 0:1',
            'rtmpPushUrl' => 'rtmp://live.example.com/app/key',
        ]);

        self::assertContains('VLC/3.0', $args);
        self::assertContains('-headers', $args);
        self::assertContains("Cookie: session=abc\r\nReferer: https://origin.example.com/", $args);
        self::assertContains('-http_proxy', $args);
        self::assertContains('http://proxy.example.com:3128', $args);
        self::assertContains('256000', $args);
        $mapPos = array_search('-map', $args, true);
        self::assertIsInt($mapPos);
        self::assertSame('0:0', $args[$mapPos + 1]);
        self::assertContains('-f', $args);
        self::assertContains('rtmp://live.example.com/app/key', $args);
        // Segment output must stay before the RTMP push output.
        self::assertLessThan(
            array_search('rtmp://live.example.com/app/key', $args, true),
            array_search('-segment_list', $args, true)
        );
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
