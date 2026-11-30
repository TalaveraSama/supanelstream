<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Recording;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:recordings:run', description: 'Run scheduled stream recordings with ffmpeg.')]
final class RecordingRunnerCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly string $recordingsDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!is_dir($this->recordingsDir) && !mkdir($this->recordingsDir, 0770, true) && !is_dir($this->recordingsDir)) {
            $output->writeln('<error>Cannot create recordings directory.</error>');

            return Command::FAILURE;
        }

        $due = $this->em->createQuery(
            "SELECT r FROM App\\Entity\\Recording r WHERE r.status = 'scheduled' AND r.startsAt <= :now ORDER BY r.startsAt ASC"
        )->setParameter('now', new \DateTimeImmutable())->setMaxResults(3)->getResult();

        foreach ($due as $recording) {
            if (!$recording instanceof Recording) {
                continue;
            }
            $recording->markRunning();
            $this->em->flush();

            $path = $this->recordingsDir . '/rec-' . $recording->id()->toRfc4122() . '.ts';
            $command = '/usr/bin/ffmpeg -hide_banner -loglevel error -y -i ' . escapeshellarg($recording->stream()->sourceUrl())
                . ' -t ' . $recording->durationSeconds()
                . ' -c copy ' . escapeshellarg($path) . ' 2>&1';
            $lines = [];
            $code = 0;
            exec($command, $lines, $code);
            if ($code === 0 && is_file($path) && filesize($path) > 0) {
                $recording->markCompleted($path);
                $output->writeln(sprintf('completed %s (%d bytes)', $recording->id()->toRfc4122(), filesize($path)));
            } else {
                $recording->markFailed(implode(' ', array_slice($lines, 0, 3)) ?: 'ffmpeg failed.');
                @unlink($path);
                $output->writeln('failed ' . $recording->id()->toRfc4122());
            }
            $this->em->flush();
        }

        return Command::SUCCESS;
    }
}
