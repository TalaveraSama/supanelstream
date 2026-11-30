<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Server;
use App\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class ServerTest extends TestCase
{
    public function testValidatesEndpointAndRole(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');

        $this->expectException(\InvalidArgumentException::class);
        new Server($tenant, 'edge-1', '', 80);
    }

    public function testRejectsInvalidPort(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');

        $this->expectException(\InvalidArgumentException::class);
        new Server($tenant, 'edge-1', '10.0.0.2', 70000);
    }

    public function testHeartbeatTokenAndHealth(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');
        $server = new Server($tenant, 'edge-1', '10.0.0.2', 80, 'edge');
        $token = bin2hex(random_bytes(24));
        $server->setHeartbeatTokenHash(hash('sha256', $token));

        self::assertSame(hash('sha256', $token), $server->heartbeatTokenHash());
        self::assertFalse($server->healthy());

        $server->touch();
        self::assertTrue($server->healthy());
        self::assertNotNull($server->lastSeenAt());

        $server->setEnabled(false);
        self::assertFalse($server->healthy());
    }
}
