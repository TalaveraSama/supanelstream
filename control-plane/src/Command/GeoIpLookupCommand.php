<?php

declare(strict_types=1);

namespace App\Command;

use App\Security\GeoIpResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:geoip:lookup', description: 'Resolve the country and ASN of an IPv4 address.')]
final class GeoIpLookupCommand extends Command
{
    public function __construct(private readonly GeoIpResolver $resolver)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('ip', InputArgument::REQUIRED, 'IPv4 address');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ip = (string) $input->getArgument('ip');
        $output->writeln(json_encode(['ip' => $ip] + $this->resolver->resolve($ip), JSON_THROW_ON_ERROR));

        return Command::SUCCESS;
    }
}
