<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Recording;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:recordings:prune', description: 'Delete completed recordings older than N days.')]
final class RecordingPruneCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Retention days', '7');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = max(1, min(3650, (int) $input->getOption('days')));
        $before = (new \DateTimeImmutable())->modify('-' . $days . ' days');
        $items = $this->em->createQuery(
            "SELECT r FROM App\\Entity\\Recording r WHERE r.status = 'completed' AND r.createdAt < :before"
        )->setParameter('before', $before)->getResult();

        $deleted = 0;
        foreach ($items as $recording) {
            if (!$recording instanceof Recording) {
                continue;
            }
            if ($recording->outputPath() !== null && is_file($recording->outputPath())) {
                @unlink($recording->outputPath());
            }
            $this->em->remove($recording);
            $deleted++;
        }
        $this->em->flush();
        $output->writeln(sprintf('pruned %d recording(s) older than %d day(s)', $deleted, $days));

        return Command::SUCCESS;
    }
}
