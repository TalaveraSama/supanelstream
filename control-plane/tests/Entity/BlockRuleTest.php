<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\BlockRule;
use PHPUnit\Framework\TestCase;

final class BlockRuleTest extends TestCase
{
    public function testCreatesAndToggles(): void
    {
        $rule = new BlockRule('ip', '203.0.113.0/24', 'abuse');
        self::assertSame('ip', $rule->type());
        self::assertSame('203.0.113.0/24', $rule->value());
        self::assertTrue($rule->enabled());
        $rule->setEnabled(false);
        self::assertFalse($rule->enabled());
    }

    public function testRejectsInvalidTypeAndEmptyValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new BlockRule('continent', 'EU');
    }

    public function testRejectsEmptyValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new BlockRule('ua', '   ');
    }
}

