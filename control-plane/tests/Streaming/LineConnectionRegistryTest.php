<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\LineConnectionRegistry;
use PHPUnit\Framework\TestCase;

final class LineConnectionRegistryTest extends TestCase
{
    public function testRegistersOnlyUpToMaxConnections(): void
    {
        $registry = new LineConnectionRegistry();

        self::assertTrue($registry->register('line-1', 's1', '10.0.0.1', 2, 100));
        self::assertTrue($registry->register('line-1', 's2', '10.0.0.2', 2, 101));
        self::assertFalse($registry->register('line-1', 's3', '10.0.0.3', 2, 102));

        self::assertSame(2, $registry->countActive('line-1'));
        self::assertSame(['10.0.0.1', '10.0.0.2'], array_column($registry->active('line-1'), 'ip'));
    }

    public function testClosingASessionFreesASlot(): void
    {
        $registry = new LineConnectionRegistry();
        $registry->register('line-1', 's1', '10.0.0.1', 2, 100);
        $registry->register('line-1', 's2', '10.0.0.2', 2, 101);

        $registry->close('line-1', 's1', 200);

        self::assertSame(1, $registry->countActive('line-1'));
        self::assertTrue($registry->register('line-1', 's3', '10.0.0.3', 2, 201));
        self::assertSame(2, $registry->countActive('line-1'));
    }

    public function testLinesAreIndependent(): void
    {
        $registry = new LineConnectionRegistry();
        self::assertTrue($registry->register('line-a', 's1', '10.0.0.1', 1, 100));
        self::assertFalse($registry->register('line-a', 's2', '10.0.0.2', 1, 101));
        self::assertTrue($registry->register('line-b', 's3', '10.0.0.3', 1, 102));

        self::assertSame(1, $registry->countActive('line-a'));
        self::assertSame(1, $registry->countActive('line-b'));
    }

    public function testClosingUnknownSessionIsANoOp(): void
    {
        $registry = new LineConnectionRegistry();
        $registry->register('line-1', 's1', '10.0.0.1', 2, 100);

        $registry->close('line-1', 'missing', 200);

        self::assertSame(1, $registry->countActive('line-1'));
    }
}
