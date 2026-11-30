<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Builds the exact segment command observed on XUI.one 1.5.13.
 *
 * Copy mode keeps the source codecs and adds the fetch user-agent; transcode
 * mode replaces the codec flags with the profile values and omits the
 * user-agent, exactly as captured in the lab.
 */
final class FfmpegSegmentCommand
{
    /**
     * @param array{
     *     binary: string,
     *     source: string,
     *     streamId: int,
     *     outputDir: string,
     *     mode?: 'copy'|'transcode',
     *     progressBase?: string,
     *     userAgent?: string|null,
     *     videoCodec?: string,
     *     audioCodec?: string,
     *     videoBitrate?: string,
     *     audioBitrate?: string,
     *     preset?: string,
     *     headers?: string|null,
     *     cookie?: string|null,
     *     httpProxy?: string|null,
     *     probesize?: int|string|null,
     *     customMap?: string|null,
     *     rtmpPushUrl?: string|null
     * } $options
     *
     * @return list<string>
     */
    public static function build(array $options): array
    {
        $mode = $options['mode'] ?? 'copy';
        $streamId = (int) $options['streamId'];
        $outputDir = rtrim($options['outputDir'], '/');
        $progressBase = rtrim($options['progressBase'] ?? 'http://127.0.0.1:80', '/');

        $args = [
            $options['binary'],
            '-y',
            '-nostdin',
            '-hide_banner',
            '-loglevel',
            'warning',
            '-err_detect',
            'ignore_err',
        ];

        if ($mode === 'copy') {
            $args[] = '-user_agent';
            $args[] = $options['userAgent'] ?? 'Mozilla/5.0';
        } elseif (!empty($options['userAgent'])) {
            // Per-stream User Agent (XUI Advanced/Sources) also applies to transcodes.
            $args[] = '-user_agent';
            $args[] = (string) $options['userAgent'];
        }

        $headerLines = [];
        if (!empty($options['cookie'])) {
            $headerLines[] = 'Cookie: ' . $options['cookie'];
        }
        if (!empty($options['headers'])) {
            $headerLines[] = trim((string) $options['headers']);
        }
        if ($headerLines !== []) {
            // Normalize every line to LF first, then convert to CRLF once —
            // a sequential str_replace would double the CR of existing CRLFs.
            $lines = array_map(
                static fn (string $line): string => str_replace(["\r\n", "\r"], "\n", $line),
                $headerLines
            );
            $args[] = '-headers';
            $args[] = str_replace("\n", "\r\n", implode("\n", $lines));
        }
        if (!empty($options['httpProxy'])) {
            $args[] = '-http_proxy';
            $args[] = (string) $options['httpProxy'];
        }

        $probesize = '5000000';
        if (isset($options['probesize']) && (int) $options['probesize'] > 0) {
            $probesize = (string) (int) $options['probesize'];
        }

        array_push(
            $args,
            '-fflags', '+genpts',
            '-async', '1',
            '-re',
            '-probesize', $probesize,
            '-analyzeduration', '5000000',
            '-progress', $progressBase . '/progress?stream_id=' . $streamId,
            '-i', $options['source'],
        );

        // XUI "Custom map": explicit input selection, e.g. "-map 0:0 -map 0:1".
        if (!empty($options['customMap']) && preg_match_all('/-map\s+\S+/', (string) $options['customMap'], $matches) > 0) {
            foreach ($matches[0] as $mapArg) {
                array_push($args, ...preg_split('/\s+/', trim($mapArg)));
            }
        }

        if ($mode === 'copy') {
            array_push($args, '-acodec', 'copy', '-vcodec', 'copy', '-scodec', 'copy');
        } else {
            array_push(
                $args,
                '-vcodec', $options['videoCodec'] ?? 'libx264',
                '-acodec', $options['audioCodec'] ?? 'aac',
                '-b:v', $options['videoBitrate'] ?? '800k',
                '-b:a', $options['audioBitrate'] ?? '128k',
                '-preset', $options['preset'] ?? 'veryfast',
                '-scodec', 'copy',
            );
        }

        array_push(
            $args,
            '-individual_header_trailer', '0',
            '-f', 'segment',
            '-segment_format', 'mpegts',
            '-segment_time', '10',
            '-segment_list_size', '6',
            '-segment_format_options', 'mpegts_flags=+initial_discontinuity:mpegts_copyts=1',
            '-segment_list_type', 'm3u8',
            '-segment_list_flags', '+live+delete',
            '-segment_list', $outputDir . '/' . $streamId . '_.m3u8',
            $outputDir . '/' . $streamId . '_%d.ts',
        );

        // XUI "RTMP Push": second output pushing the (copied) rendition.
        if (!empty($options['rtmpPushUrl'])) {
            array_push($args, '-c', 'copy', '-f', 'flv', (string) $options['rtmpPushUrl']);
        }

        return $args;
    }
}
