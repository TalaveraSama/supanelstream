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
        new Server($tenant, 'lb-1', '', 80);
    }

    public function testRejectsInvalidPort(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');

        $this->expectException(\InvalidArgumentException::class);
        new Server($tenant, 'lb-1', '10.0.0.2', 70000);
    }

    public function testRejectsLegacyEdgeRole(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');

        $this->expectException(\InvalidArgumentException::class);
        new Server($tenant, 'edge-1', '10.0.0.2', 80, 'edge');
    }

    public function testHeartbeatTokenAndHealth(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');
        $server = new Server($tenant, 'lb-1', '10.0.0.2', 80, 'lb');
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

    public function testMainServerIsAlwaysHealthyAndInstalled(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');
        $main = new Server($tenant, 'main', 'panel.example.com', 80, 'main');

        self::assertTrue($main->healthy());
        self::assertTrue($main->routable());
        self::assertSame('installed', $main->installStatus());
    }

    public function testLbStartsPendingAndIsHeldBackUntilInstalled(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');
        $lb = new Server($tenant, 'lb-1', '10.0.0.5', 8090, 'lb');

        self::assertSame('pending', $lb->installStatus());
        $lb->touch();
        self::assertTrue($lb->healthy());
        self::assertFalse($lb->routable(), 'pending nodes must not receive traffic');

        $lb->recordInstall(true, 'ssh reachable; stream reachable');
        self::assertSame('installed', $lb->installStatus());
        self::assertTrue($lb->routable());
        self::assertNotNull($lb->installedAt());
    }

    public function testInstallFailureAndStatsRecording(): void
    {
        $tenant = new Tenant('Tenant', 'tenant');
        $lb = new Server($tenant, 'lb-2', '10.0.0.6', 8090, 'lb');
        $lb->touch();

        $lb->recordInstall(false, 'ssh 10.0.0.6:22 unreachable');
        self::assertSame('failed', $lb->installStatus());
        self::assertNull($lb->installedAt());
        self::assertFalse($lb->routable());

        $lb->recordStats(['cpu_percent' => 12.5, 'memory_percent' => 48, 'connections' => 37, 'evil' => 'drop']);
        $stats = $lb->stats();
        self::assertIsArray($stats);
        self::assertSame(12.5, $stats['cpu_percent']);
        self::assertSame(48, $stats['memory_percent']);
        self::assertArrayNotHasKey('evil', $stats);
        self::assertNotNull($lb->statsAt());
    }
}
