<?php

declare(strict_types=1);

namespace App\Command;

use App\Streaming\StreamReconciler;
use App\Streaming\StreamStateStore;
use App\Streaming\StreamWorker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:stream:tick', description: 'Run one reconciliation tick for a stream')]
final class StreamTickCommand extends Command
{
    public function __construct(
        private readonly StreamReconciler $reconciler,
        private readonly StreamWorker $worker,
        private readonly StreamStateStore $state,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('streamId', InputArgument::REQUIRED, 'Numeric stream id')
            ->addArgument('source', InputArgument::REQUIRED, 'Origin URL')
            ->addOption('output', null, InputOption::VALUE_REQUIRED, 'Segment output directory', '/tmp/fork-panel-streams')
            ->addOption('mode', null, InputOption::VALUE_REQUIRED, 'copy or transcode', 'copy')
            ->addOption('binary', null, InputOption::VALUE_REQUIRED, 'ffmpeg binary', 'ffmpeg');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $streamId = (int) $input->getArgument('streamId');
        $state = $this->state->load($streamId);
        $this->worker->restore($state['pid'], $state['recoveredAt']);

        $decision = $this->reconciler->tick([
            'binary' => (string) $input->getOption('binary'),
            'source' => (string) $input->getArgument('source'),
            'streamId' => $streamId,
            'outputDir' => (string) $input->getOption('output'),
            'mode' => (string) $input->getOption('mode'),
        ]);

        $this->state->save($streamId, $this->worker->state());
        $output->writeln($decision);

        return Command::SUCCESS;
    }
}
