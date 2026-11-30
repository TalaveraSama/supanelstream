<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\AuditLog;
use App\Entity\Tenant;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class AuditLogTest extends TestCase
{
    public function testNormalizesAndTruncates(): void
    {
        $tenant = new Tenant('Demo', 'demo');
        $user = new User($tenant, 'owner@example.com', password_hash('secret', PASSWORD_ARGON2ID), ['ROLE_OWNER']);
        $log = new AuditLog($tenant, $user, 'post', '/api/v1/lines/' . str_repeat('x', 300), 201, '203.0.113.10');

        self::assertSame('POST', $log->method());
        self::assertLessThanOrEqual(255, strlen($log->path()));
        self::assertSame($user, $log->actor());
        self::assertSame(201, $log->status());
        self::assertSame('203.0.113.10', $log->ip());
    }
}
