<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Parses the key=value progress text ffmpeg emits with -progress.
 *
 * The observed engine forwards that text to a local endpoint and keeps one
 * JSON progress file per stream; this reproduces the parsing half without
 * copying anything from the original panel.
 */
final class ProgressParser
{
    /**
     * @return array<string, int|float|string>
     */
    public static function parse(string $text): array
    {
        $parsed = [];

        foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = strtolower(trim($key));
            $value = trim($value);
            if ($key === '' || $value === '') {
                continue;
            }

            if (!is_numeric($value)) {
                // Values such as 1817.5kbits/s, 00:00:21.6 or continue are
                // kept verbatim: casting them to int loses the payload.
                $parsed[$key] = $value;

                continue;
            }

            $parsed[$key] = str_contains($value, '.') ? (float) $value : (int) $value;
        }

        return $parsed;
    }
}
