<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Provider;
use App\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class ProviderTest extends TestCase
{
    public function testLifecycleAndValidation(): void
    {
        $provider = new Provider(new Tenant('Demo', 'demo'), 'Origin', 'm3u', 'https://origin.example.com/list.m3u');
        self::assertSame('unknown', $provider->lastStatus());
        $provider->markCheck('ok');
        self::assertSame('ok', $provider->lastStatus());
        self::assertNotNull($provider->lastCheckAt());
        $provider->markCheck('error', 'timeout');
        self::assertSame('error', $provider->lastStatus());
        self::assertSame('timeout', $provider->lastError());
    }

    public function testRejectsNonHttpUrl(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Provider(new Tenant('Demo', 'demo'), 'Bad', 'm3u', 'file:///etc/passwd');
    }
}
