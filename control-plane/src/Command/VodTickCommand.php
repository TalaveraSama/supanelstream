<?php

declare(strict_types=1);

namespace App\Command;

use App\Streaming\VodWorker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:vod:tick', description: 'Run one VOD queue tick (claim, start, finish jobs)')]
final class VodTickCommand extends Command
{
    public function __construct(
        private readonly VodWorker $worker,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $summary = $this->worker->tick();

        $output->writeln(json_encode($summary, JSON_THROW_ON_ERROR));

        return Command::SUCCESS;
    }
}
