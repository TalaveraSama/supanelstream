<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:create-admin', description: 'Create a tenant and an owner user')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED)
            ->addArgument('password', InputArgument::REQUIRED)
            ->addArgument('tenant', InputArgument::REQUIRED, 'Tenant name')
            ->addArgument('slug', InputArgument::REQUIRED, 'Tenant slug');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        $password = (string) $input->getArgument('password');
        $tenantName = (string) $input->getArgument('tenant');
        $slug = (string) $input->getArgument('slug');

        if (strlen($password) < 12) {
            $io->error('Password must be at least 12 characters.');

            return Command::FAILURE;
        }
        if ($this->users->findOneBy(['email' => $email]) !== null) {
            $io->error('A user with that email already exists.');

            return Command::FAILURE;
        }

        $tenant = $this->em->getRepository(Tenant::class)->findOneBy(['slug' => $slug]);
        if ($tenant === null) {
            $tenant = new Tenant($tenantName, $slug);
            $this->em->persist($tenant);
        }

        $user = new User($tenant, $email, '', ['ROLE_OWNER']);
        $user->setPasswordHash($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        $io->success(sprintf('Owner %s created in tenant %s.', $email, $slug));

        return Command::SUCCESS;
    }
}
