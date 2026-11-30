<?php

declare(strict_types=1);

namespace App\Streaming;

final class ProcOpenRunner implements ProcessRunner
{
    public function start(array $argv): int
    {
        $command = implode(' ', array_map('escapeshellarg', $argv)) . ' >/dev/null 2>&1 & echo $!';
        $pid = (int) shell_exec($command);

        if ($pid <= 0) {
            throw new \RuntimeException('Unable to start the stream process.');
        }

        return $pid;
    }

    public function stop(int $pid): void
    {
        if ($pid > 0 && function_exists('posix_kill')) {
            @posix_kill($pid, 9);
        }
    }

    public function isAlive(int $pid): bool
    {
        if ($pid <= 0 || !function_exists('posix_kill')) {
            return false;
        }

        return @posix_kill($pid, 0);
    }
}
