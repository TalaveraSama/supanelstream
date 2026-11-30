<?php

declare(strict_types=1);

namespace App\Service;

final class MaintenanceService
{
    public function __construct(private readonly string $flagFile)
    {
    }

    public function active(): bool
    {
        return is_file($this->flagFile);
    }

    public function set(bool $enabled): void
    {
        $dir = dirname($this->flagFile);
        if ($enabled) {
            if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
                throw new \RuntimeException('Cannot create maintenance flag directory.');
            }
            file_put_contents($this->flagFile, gmdate('c') . "\n");
            return;
        }
        @unlink($this->flagFile);
    }
}
