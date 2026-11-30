<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\StreamTickCommand;
use App\Streaming\ProcessRunner;
use App\Streaming\SourceProbe;
use App\Streaming\StreamReconciler;
use App\Streaming\StreamStateStore;
use App\Streaming\StreamSupervisor;
use App\Streaming\StreamWorker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class StreamTickCommandTest extends TestCase
{
    public function testReportsOfflineWhenOriginIsDownAndPersistsState(): void
    {
        [$tester, $store, $runner] = $this->command(false);

        $tester->execute(['streamId' => '5', 'source' => 'https://origin.example.com/live.m3u8']);

        self::assertSame('offline', trim($tester->getDisplay()));
        self::assertCount(0, $runner->started);
        self::assertNull($store->load(5)['pid']);
        self::assertNotNull($store->load(5)['offlineSince']);
    }

    public function testWaitsAndStoresRecoveryTime(): void
    {
        [$tester, $store] = $this->command(true);

        $tester->execute(['streamId' => '5', 'source' => 'https://origin.example.com/live.m3u8']);

        self::assertSame('wait', trim($tester->getDisplay()));
        $state = $store->load(5);
        self::assertNull($state['pid']);
        self::assertNotNull($state['recoveredAt']);
    }

    public function testRestartsFromPersistedRecoveryState(): void
    {
        [$tester, $store, $runner] = $this->command(true);
        $store->save(5, ['pid' => null, 'recoveredAt' => time() - 61, 'offlineSince' => null, 'restartFailures' => 0]);

        $tester->execute(['streamId' => '5', 'source' => 'https://origin.example.com/live.m3u8']);

        self::assertSame('restart', trim($tester->getDisplay()));
        self::assertCount(1, $runner->started);
        self::assertSame(4242, $store->load(5)['pid']);
    }

    /**
     * @return array{CommandTester, StreamStateStore, ProcessRunner}
     */
    private function command(bool $available): array
    {
        $runner = new class implements ProcessRunner {
            /** @var list<list<string>> */
            public array $started = [];

            public function start(array $argv): int
            {
                $this->started[] = $argv;

                return 4242;
            }

            public function stop(int $pid): void
            {
            }

            public function isAlive(int $pid): bool
            {
                return false;
            }
        };
        $probe = new class($available) implements SourceProbe {
            public function __construct(private readonly bool $available)
            {
            }

            public function isAvailable(string $url): bool
            {
                return $this->available;
            }
        };
        $store = new StreamStateStore(sys_get_temp_dir() . '/fpc-state-' . bin2hex(random_bytes(4)));
        $worker = new StreamWorker(new StreamSupervisor($runner));
        $command = new StreamTickCommand(new StreamReconciler($worker, $probe), $worker, $store);

        return [new CommandTester($command), $store, $runner];
    }
}
