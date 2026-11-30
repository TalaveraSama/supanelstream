<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Builds the VOD copy command used by the queue worker: one ffmpeg run per
 * movie that lands a fast-start MP4 under the content directory, so the file
 * endpoint can serve it as video/mp4.
 */
final class VodCommand
{
    /**
     * @param array{binary: string, source: string, target: string} $options
     *
     * @return list<string>
     */
    public static function build(array $options): array
    {
        return [
            $options['binary'],
            '-y',
            '-nostdin',
            '-hide_banner',
            '-loglevel',
            'warning',
            '-fflags',
            '+genpts',
            '-i',
            $options['source'],
            '-map',
            '0',
            '-c',
            'copy',
            '-movflags',
            '+faststart',
            $options['target'],
        ];
    }
}
