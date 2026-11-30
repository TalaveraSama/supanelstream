<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\ReleaseService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:release:manifest', description: 'Write the signed release manifest.')]
final class ReleaseManifestCommand extends Command
{
    public function __construct(private readonly ReleaseService $releases)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Output path', 'var/release-manifest.json');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = (string) $input->getOption('output');
        if (!str_starts_with($path, '/')) {
            $path = getcwd() . '/' . $path;
        }
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            $output->writeln('<error>Cannot create output directory.</error>');

            return Command::FAILURE;
        }
        $payload = $this->releases->signed();
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        $output->writeln($path);

        return Command::SUCCESS;
    }
}
