<?php

declare(strict_types=1);

namespace App\Streaming;

interface SourceProbe
{
    public function isAvailable(string $url): bool;
}
