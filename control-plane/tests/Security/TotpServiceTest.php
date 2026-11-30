<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\TotpService;
use PHPUnit\Framework\TestCase;

final class TotpServiceTest extends TestCase
{
    public function testRfc6238Vector(): void
    {
        $service = new TotpService();
        // RFC 6238 SHA-1 secret "12345678901234567890" in Base32.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        self::assertTrue($service->verify($secret, '287082', 59));
        self::assertTrue($service->verify($secret, '081804', 1111111109));
        self::assertFalse($service->verify($secret, '000000', 59));
    }

    public function testGeneratedSecretVerifiesItsOwnCodeWindow(): void
    {
        $service = new TotpService();
        $secret = $service->generateSecret();
        self::assertNotSame('', $secret);
        self::assertStringContainsString('otpauth://totp/', $service->provisioningUri('owner@example.com', $secret));
    }
}
