<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Streaming\ProgressStore;
use PHPUnit\Framework\TestCase;

final class ProgressStoreTest extends TestCase
{
    public function testReadReturnsNullWhenThereIsNoFile(): void
    {
        $store = new ProgressStore($this->directory());

        self::assertNull($store->read(4));
    }

    public function testWriteAndReadRoundTripUsesTheObservedLayout(): void
    {
        $store = new ProgressStore($this->directory());

        $store->write(4, ['frame' => 540, 'speed' => '1.01x']);

        self::assertFileExists($this->directory() . '/4_.progress');
        $data = $store->read(4);
        self::assertNotNull($data);
        self::assertSame(540, $data['frame']);
        self::assertSame('1.01x', $data['speed']);
        self::assertSame(4, $data['stream_id']);
        self::assertIsInt($data['updated_at']);
    }

    public function testForgetRemovesTheFile(): void
    {
        $store = new ProgressStore($this->directory());
        $store->write(4, ['frame' => 1]);
        $store->forget(4);

        self::assertNull($store->read(4));
    }

    private ?string $directory = null;

    private function directory(): string
    {
        return $this->directory ??= sys_get_temp_dir() . '/fpc-progress-test-' . bin2hex(random_bytes(5));
    }
}
