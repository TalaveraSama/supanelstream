<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\StreamStateStore;
use PHPUnit\Framework\TestCase;

final class StreamStateStoreTest extends TestCase
{
    public function testMissingFileReturnsDefaults(): void
    {
        $store = new StreamStateStore($this->directory());

        self::assertSame(['pid' => null, 'recoveredAt' => null, 'offlineSince' => null, 'restartFailures' => 0], $store->load(7));
    }

    public function testSaveAndLoadRoundTrip(): void
    {
        $store = new StreamStateStore($this->directory());
        $store->save(7, ['pid' => 123, 'recoveredAt' => 456, 'offlineSince' => null, 'restartFailures' => 0]);

        self::assertSame(['pid' => 123, 'recoveredAt' => 456, 'offlineSince' => null, 'restartFailures' => 0], $store->load(7));
    }

    public function testSaveAndLoadBackOffState(): void
    {
        $store = new StreamStateStore($this->directory());
        $store->save(7, ['pid' => null, 'recoveredAt' => null, 'offlineSince' => 1000, 'restartFailures' => 3]);

        self::assertSame(['pid' => null, 'recoveredAt' => null, 'offlineSince' => 1000, 'restartFailures' => 3], $store->load(7));
    }

    public function testCorruptFileFallsBackToDefaults(): void
    {
        $directory = $this->directory();
        mkdir($directory, 0775, true);
        file_put_contents($directory . '/9.json', '{not-json');

        $store = new StreamStateStore($directory);

        self::assertSame(['pid' => null, 'recoveredAt' => null, 'offlineSince' => null, 'restartFailures' => 0], $store->load(9));
    }

    public function testCreatesNestedDirectory(): void
    {
        $directory = $this->directory() . '/nested/deep';
        $store = new StreamStateStore($directory);

        $store->save(1, ['pid' => 10, 'recoveredAt' => null]);

        self::assertFileExists($directory . '/1.json');
    }

    private function directory(): string
    {
        return sys_get_temp_dir() . '/fpc-state-test-' . bin2hex(random_bytes(5));
    }
}
