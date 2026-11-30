<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Server;
use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:servers:self-register', description: 'Upsert the panel main node and refresh its heartbeat.')]
final class SelfRegisterServerCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('host', null, InputOption::VALUE_REQUIRED, 'Panel host', '127.0.0.1')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Panel port', '8090')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Server name', 'panel-main');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tenant = $this->em->getRepository(Tenant::class)->findOneBy([], ['createdAt' => 'ASC']);
        if (!$tenant instanceof Tenant) {
            $output->writeln('<error>No tenant exists.</error>');

            return Command::FAILURE;
        }

        $name = (string) $input->getOption('name');
        $server = $this->em->getRepository(Server::class)->findOneBy(['tenant' => $tenant, 'name' => $name]);
        if (!$server instanceof Server) {
            $server = new Server($tenant, $name, (string) $input->getOption('host'), (int) $input->getOption('port'), 'main');
            $this->em->persist($server);
        }
        $server->setEndpoint((string) $input->getOption('host'), (int) $input->getOption('port'));
        $server->setRole('main');
        $server->setEnabled(true);
        $server->touch();
        $this->em->flush();

        $output->writeln(sprintf('server %s heartbeat %s', $server->name(), $server->lastSeenAt()?->format(\DATE_ATOM) ?? 'never'));

        return Command::SUCCESS;
    }
}
