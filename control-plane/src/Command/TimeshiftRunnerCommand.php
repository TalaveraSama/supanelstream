<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Stream;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:timeshift:run', description: 'Keep rolling HLS archives for timeshift-enabled live streams.')]
final class TimeshiftRunnerCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly string $archiveDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!is_dir($this->archiveDir) && !mkdir($this->archiveDir, 0770, true) && !is_dir($this->archiveDir)) {
            $output->writeln('<error>Cannot create timeshift directory.</error>');

            return Command::FAILURE;
        }

        $streams = $this->em->createQuery(
            "SELECT s FROM App\\Entity\\Stream s WHERE s.kind = 'live' AND s.enabled = true AND s.timeshiftEnabled = true"
        )->getResult();
        $enabledIds = [];
        foreach ($streams as $stream) {
            if (!$stream instanceof Stream) {
                continue;
            }
            $id = $stream->id()->toRfc4122();
            $enabledIds[$id] = true;
            $this->ensureRunning($stream, $id, $output);
        }

        foreach (glob($this->archiveDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $id = basename($dir);
            if (isset($enabledIds[$id])) {
                continue;
            }
            $pid = $this->readPid($dir);
            if ($pid > 0 && is_dir('/proc/' . $pid)) {
                if (function_exists('posix_kill')) {
                    @posix_kill($pid, 15);
                } else {
                    @exec('kill -15 ' . (int) $pid);
                }
            }
            @unlink($dir . '/ffmpeg.pid');
        }

        return Command::SUCCESS;
    }

    private function ensureRunning(Stream $stream, string $id, OutputInterface $output): void
    {
        $dir = $this->archiveDir . '/' . $id;
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            $output->writeln(sprintf('<error>Cannot create %s</error>', $dir));

            return;
        }
        $pid = $this->readPid($dir);
        if ($pid > 0 && is_dir('/proc/' . $pid)) {
            return;
        }

        $segments = min(21600, max(90, $stream->timeshiftHours() * 900));
        $command = 'nohup /usr/bin/ffmpeg -hide_banner -loglevel error -y -i ' . escapeshellarg($stream->sourceUrl())
            . ' -c copy -f hls -hls_time 4 -hls_list_size ' . $segments
            . ' -hls_flags delete_segments+append_list+omit_endlist'
            . ' -hls_segment_filename ' . escapeshellarg($dir . '/seg-%06d.ts')
            . ' ' . escapeshellarg($dir . '/index.m3u8')
            . ' > ' . escapeshellarg($dir . '/ffmpeg.log') . ' 2>&1 & echo $!';
        $newPid = (int) trim((string) shell_exec($command));
        if ($newPid > 0) {
            file_put_contents($dir . '/ffmpeg.pid', (string) $newPid);
            $output->writeln(sprintf('started timeshift for %s pid=%d', $id, $newPid));
        } else {
            $output->writeln(sprintf('failed to start timeshift for %s', $id));
        }
    }

    private function readPid(string $dir): int
    {
        $file = $dir . '/ffmpeg.pid';
        if (!is_file($file)) {
            return 0;
        }

        return (int) trim((string) file_get_contents($file));
    }
}
