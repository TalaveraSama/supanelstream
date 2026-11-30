<?php

declare(strict_types=1);

namespace App\Streaming;

/**
 * Stream supervisor for the behaviour observed on XUI.one 1.5.13:
 * a dead process is not restarted while the origin is unavailable, a restart
 * is attempted around 60 seconds after connectivity returns, and repeated
 * failed restarts escalate the delay up to a hard cap (back-off), which is
 * what keeps a flapping origin from hammering the network.
 */
final class StreamSupervisor
{
    public const RESTART_DELAY_SECONDS = 60;

    public const OFFLINE_ESCALATION_SECONDS = 150;

    public const RESTART_BACKOFF_CAP_SECONDS = 900;


    public function __construct(private readonly ProcessRunner $runner)
    {
    }

    /**
     * @param array{
     *     binary: string,
     *     source: string,
     *     streamId: int,
     *     outputDir: string,
     *     mode?: 'copy'|'transcode',
     *     progressBase?: string,
     *     userAgent?: string,
     *     videoCodec?: string,
     *     audioCodec?: string,
     *     videoBitrate?: string,
     *     audioBitrate?: string,
     *     preset?: string
     * } $options
     */
    public function start(array $options): int
    {
        return $this->runner->start(FfmpegSegmentCommand::build($options));
    }

    public function stop(int $pid): void
    {
        $this->runner->stop($pid);
    }

    public function isAlive(int $pid): bool
    {
        return $this->runner->isAlive($pid);
    }

    /**
     * @return 'keep'|'offline'|'wait'|'restart'
     */
    public function decide(bool $sourceAvailable, bool $processAlive, int $secondsSinceRecovery, int $restartFailures = 0): string
    {
        if ($processAlive) {
            return 'keep';
        }

        if (!$sourceAvailable) {
            return 'offline';
        }

        return $secondsSinceRecovery >= self::backoffDelay($restartFailures) ? 'restart' : 'wait';
    }

    /**
     * Restart delay after repeated failed restarts: 60 s, 120 s, 240 s, 480 s
     * and then a 900 s cap. The first attempt uses the observed 60 s delay.
     */
    public static function backoffDelay(int $restartFailures): int
    {
        if ($restartFailures <= 0) {
            return self::RESTART_DELAY_SECONDS;
        }

        $delay = self::RESTART_DELAY_SECONDS;
        for ($i = 0; $i < $restartFailures; ++$i) {
            $delay *= 2;
            if ($delay >= self::RESTART_BACKOFF_CAP_SECONDS) {
                return self::RESTART_BACKOFF_CAP_SECONDS;
            }
        }

        return $delay;
    }
}
