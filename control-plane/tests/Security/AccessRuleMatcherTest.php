<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\AccessRuleMatcher;
use PHPUnit\Framework\TestCase;

final class AccessRuleMatcherTest extends TestCase
{
    public function testEmptyRulesAllowEverything(): void
    {
        self::assertTrue(AccessRuleMatcher::ipAllowed('203.0.113.10', []));
        self::assertTrue(AccessRuleMatcher::userAgentAllowed('Anything', []));
    }

    public function testExactIpAndIpv4Cidr(): void
    {
        self::assertTrue(AccessRuleMatcher::ipAllowed('203.0.113.10', ['203.0.113.10']));
        self::assertFalse(AccessRuleMatcher::ipAllowed('203.0.113.11', ['203.0.113.10']));
        self::assertTrue(AccessRuleMatcher::ipAllowed('203.0.113.11', ['203.0.113.0/24']));
        self::assertFalse(AccessRuleMatcher::ipAllowed('203.0.114.1', ['203.0.113.0/24']));
    }

    public function testIpv6Cidr(): void
    {
        self::assertTrue(AccessRuleMatcher::ipAllowed('2001:db8::1', ['2001:db8::/32']));
        self::assertFalse(AccessRuleMatcher::ipAllowed('2001:db9::1', ['2001:db8::/32']));
    }

    public function testInvalidIpIsDenied(): void
    {
        self::assertFalse(AccessRuleMatcher::ipAllowed('not-an-ip', ['0.0.0.0/0']));
    }

    public function testUserAgentRules(): void
    {
        self::assertTrue(AccessRuleMatcher::userAgentAllowed('VLC/3.0.20 LibVLC/3.0.20', ['#VLC#i']));
        self::assertTrue(AccessRuleMatcher::userAgentAllowed('Mozilla/5.0', ['Mozilla/5.0']));
        self::assertFalse(AccessRuleMatcher::userAgentAllowed('curl/8.0', ['#VLC#i']));
        self::assertFalse(AccessRuleMatcher::userAgentAllowed('', ['#VLC#i']));
    }
}
