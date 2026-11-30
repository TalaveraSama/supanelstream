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
            ->addOption('binary', null, InputOption::VALUE_REQUIRED, 'ffmpeg binary', 'ffmpeg')
            ->addOption('user-agent', null, InputOption::VALUE_REQUIRED, 'Fetch user agent (empty = default)', '')
            ->addOption('headers', null, InputOption::VALUE_REQUIRED, 'Extra request headers (CRLF-separated)', '')
            ->addOption('http-proxy', null, InputOption::VALUE_REQUIRED, 'HTTP proxy URL for the fetch', '')
            ->addOption('probesize', null, InputOption::VALUE_REQUIRED, 'ffmpeg probesize (0 = default)', '0')
            ->addOption('map', null, InputOption::VALUE_REQUIRED, 'Custom -map selection', '')
            ->addOption('rtmp', null, InputOption::VALUE_REQUIRED, 'RTMP push URL (empty = none)', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $streamId = (int) $input->getArgument('streamId');
        $state = $this->state->load($streamId);
        $this->worker->restore($state['pid'], $state['recoveredAt']);

        $nullable = static fn (string $option): ?string => trim((string) $option) !== '' ? trim((string) $option) : null;

        $decision = $this->reconciler->tick([
            'binary' => (string) $input->getOption('binary'),
            'source' => (string) $input->getArgument('source'),
            'streamId' => $streamId,
            'outputDir' => (string) $input->getOption('output'),
            'mode' => (string) $input->getOption('mode'),
            'userAgent' => $nullable((string) $input->getOption('user-agent')),
            'headers' => $nullable((string) $input->getOption('headers')),
            'httpProxy' => $nullable((string) $input->getOption('http-proxy')),
            'probesize' => (int) $input->getOption('probesize') > 0 ? (int) $input->getOption('probesize') : null,
            'customMap' => $nullable((string) $input->getOption('map')),
            'rtmpPushUrl' => $nullable((string) $input->getOption('rtmp')),
        ]);

        $this->state->save($streamId, $this->worker->state());
        $output->writeln($decision);

        return Command::SUCCESS;
    }
}
