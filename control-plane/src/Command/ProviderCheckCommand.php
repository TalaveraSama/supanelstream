<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Provider;
use App\Service\ProviderHealthService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:providers:check', description: 'Health-check enabled provider sources.')]
final class ProviderCheckCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ProviderHealthService $health,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $providers = $this->em->getRepository(Provider::class)->findBy(['enabled' => true], ['name' => 'ASC']);
        $ok = 0;
        $errors = 0;
        foreach ($providers as $provider) {
            $this->health->check($provider);
            if ($provider->lastStatus() === 'ok') {
                $ok++;
            } else {
                $errors++;
            }
        }
        $this->em->flush();
        $output->writeln(sprintf('providers checked: %d ok, %d error', $ok, $errors));

        return Command::SUCCESS;
    }
}
