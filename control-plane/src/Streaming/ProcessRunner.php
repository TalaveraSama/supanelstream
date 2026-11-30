<?php

declare(strict_types=1);

namespace App\Streaming;

interface ProcessRunner
{
    /**
     * @param list<string> $argv
     */
    public function start(array $argv): int;

    public function stop(int $pid): void;

    public function isAlive(int $pid): bool;
}
