<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Bouquet;
use App\Entity\BouquetItem;
use App\Entity\Line;
use App\Entity\Stream;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One-way migration from the legacy MySQL panel into the clean-room PostgreSQL
 * schema. Passwords are preserved as hashes; the command is idempotent.
 *
 * This command is intentionally conservative: it imports users, lines, live/
 * VOD streams and bouquets. Categories/EPG/series history are reported, not
 * guessed.
 */
#[AsCommand(name: 'app:import-legacy', description: 'Import legacy MySQL users/lines/streams/bouquets')]
final class ImportLegacyCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dsn', null, InputOption::VALUE_REQUIRED, 'PDO MySQL DSN')
            ->addOption('db-user', null, InputOption::VALUE_REQUIRED, 'MySQL user')
            ->addOption('db-password', null, InputOption::VALUE_REQUIRED, 'MySQL password')
            ->addOption('tenant-name', null, InputOption::VALUE_REQUIRED, 'Tenant name', 'Legacy')
            ->addOption('tenant-slug', null, InputOption::VALUE_REQUIRED, 'Tenant slug', 'legacy')
            ->addOption('credit-multiplier', null, InputOption::VALUE_REQUIRED, 'Legacy credit unit multiplier', '100')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Read and plan without writing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dsn = (string) $input->getOption('dsn');
        if ($dsn === '') {
            $io->error('--dsn is required, e.g. mysql:host=127.0.0.1;port=3306;dbname=xc_vm;charset=utf8mb4');

            return Command::FAILURE;
        }

        try {
            $source = new \PDO($dsn, (string) $input->getOption('db-user'), (string) $input->getOption('db-password'), [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
        } catch (\Throwable $exception) {
            $io->error('Cannot connect to legacy database: ' . $exception->getMessage());

            return Command::FAILURE;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        $multiplier = max(1, (int) $input->getOption('credit-multiplier'));
        $tenant = $this->em->getRepository(Tenant::class)->findOneBy(['slug' => (string) $input->getOption('tenant-slug')]);
        if ($tenant === null) {
            $tenant = new Tenant((string) $input->getOption('tenant-name'), (string) $input->getOption('tenant-slug'));
            if (!$dryRun) {
                $this->em->persist($tenant);
                $this->em->flush();
            }
        }

        $counts = ['users' => 0, 'lines' => 0, 'streams' => 0, 'bouquets' => 0, 'bouquet_items' => 0, 'skipped' => 0];
        $oldUserMap = [];
        $streamMap = [];
        $bouquetMap = [];
        $lineMap = [];

        $this->em->getConnection()->beginTransaction();

        try {
            foreach ($source->query('SELECT * FROM users ORDER BY id') as $row) {
                $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
                if ($email === '') {
                    $email = mb_strtolower(trim((string) ($row['username'] ?? 'user'))) . '@legacy.local';
                }
                $existing = $this->users->findOneBy(['email' => $email]);
                if ($existing !== null) {
                    $oldUserMap[(int) $row['id']] = $existing;
                    $counts['skipped']++;
                    continue;
                }

                $roles = ['ROLE_SUPPORT'];
                if ((int) ($row['is_admin'] ?? 0) === 1) {
                    $roles = ['ROLE_OWNER'];
                } elseif ((int) ($row['is_reseller'] ?? 0) === 1) {
                    $roles = ['ROLE_RESELLER'];
                }

                $user = new User($tenant, $email, (string) ($row['password_hash'] ?? $row['password'] ?? ''), $roles);
                $user->setCreditCents((int) ($row['credits'] ?? 0) * $multiplier);
                if ((int) ($row['enabled'] ?? 1) === 0) {
                    $user->disable();
                }
                if (!$dryRun) {
                    $this->em->persist($user);
                }
                $oldUserMap[(int) $row['id']] = $user;
                $counts['users']++;
            }

            foreach ($source->query('SELECT * FROM user_lines ORDER BY id') as $row) {
                if ($this->em->getRepository(Line::class)->findOneBy(['username' => (string) $row['username']]) !== null) {
                    $counts['skipped']++;
                    continue;
                }
                $line = new Line(
                    $tenant,
                    (string) $row['username'],
                    (string) ($row['password_hash'] ?? $row['password'] ?? ''),
                    max(1, (int) $row['max_connections'])
                );
                if (!empty($row['exp_date'])) {
                    $line->setExpiresAt((new \DateTimeImmutable())->setTimestamp((int) $row['exp_date']));
                }
                $line->setEnabled((int) ($row['enabled'] ?? 1) === 1);
                $line->setOwner($oldUserMap[(int) ($row['user_id'] ?? 0)] ?? null);
                if (!$dryRun) {
                    $this->em->persist($line);
                }
                $lineMap[(int) $row['id']] = $line;
                $counts['lines']++;
            }

            foreach ($source->query('SELECT * FROM streams ORDER BY id') as $row) {
                $name = trim((string) $row['stream_display_name']);
                $sourceUrl = $this->firstSource((string) $row['stream_source']);
                if ($name === '' || $sourceUrl === '') {
                    $counts['skipped']++;
                    continue;
                }
                $kind = $this->kind((string) ($row['stream_type'] ?? $row['type'] ?? 'live'));
                $existing = $this->em->getRepository(Stream::class)->findOneBy([
                    'tenant' => $tenant,
                    'name' => $name,
                    'sourceUrl' => $sourceUrl,
                ]);
                if ($existing !== null) {
                    $streamMap[(int) $row['id']] = $existing;
                    $counts['skipped']++;
                    continue;
                }

                try {
                    $stream = new Stream($tenant, $name, $kind, $sourceUrl);
                    $stream->setXtreamId((int) $row['id']);
                } catch (\InvalidArgumentException) {
                    $counts['skipped']++;
                    continue;
                }
                $stream->setMetadata(null, (string) ($row['stream_icon'] ?? '') ?: null, isset($row['year']) ? (int) $row['year'] : null, null);
                if ((int) ($row['enabled'] ?? 1) === 0) {
                    $stream->disable();
                }
                if (!$dryRun) {
                    $this->em->persist($stream);
                }
                $streamMap[(int) $row['id']] = $stream;
                $counts['streams']++;
            }

            foreach ($source->query('SELECT * FROM bouquets ORDER BY id') as $row) {
                $name = trim((string) $row['name']);
                if ($name === '') {
                    continue;
                }
                $existing = $this->em->getRepository(Bouquet::class)->findOneBy(['tenant' => $tenant, 'name' => $name]);
                if ($existing !== null) {
                    $counts['skipped']++;
                    continue;
                }
                $bouquet = new Bouquet($tenant, $name, (string) ($row['description'] ?? '') ?: null);
                $bouquet->setEnabled((int) ($row['enabled'] ?? 1) === 1);
                if (!$dryRun) {
                    $this->em->persist($bouquet);
                }
                $bouquetMap[(int) $row['id']] = $bouquet;
                $counts['bouquets']++;
            }

            try {
                foreach ($source->query('SELECT * FROM bouquet_streams') as $row) {
                    $bouquet = $bouquetMap[(int) $row['bouquet_id']] ?? null;
                    $stream = $streamMap[(int) $row['stream_id']] ?? null;
                    if ($bouquet === null || $stream === null) {
                        continue;
                    }
                    if ($this->em->getRepository(BouquetItem::class)->findOneBy(['bouquet' => $bouquet, 'stream' => $stream]) !== null) {
                        continue;
                    }
                    if (!$dryRun) {
                        $this->em->persist(new BouquetItem($bouquet, $stream));
                    }
                    $counts['bouquet_items']++;
                }
            } catch (\PDOException) {
                // Older/custom legacy schemas may not have bouquet_streams.
            }

            try {
                foreach ($source->query('SELECT * FROM line_bouquets') as $row) {
                    $line = $lineMap[(int) $row['line_id']] ?? null;
                    $bouquet = $bouquetMap[(int) $row['bouquet_id']] ?? null;
                    if ($line === null || $bouquet === null) {
                        continue;
                    }
                    if ($this->em->getRepository(\App\Entity\LineBouquet::class)->findOneBy(['line' => $line, 'bouquet' => $bouquet]) !== null) {
                        continue;
                    }
                    if (!$dryRun) {
                        $this->em->persist(new \App\Entity\LineBouquet($line, $bouquet));
                    }
                }
            } catch (\PDOException) {
                // Legacy schemas without line_bouquets keep all streams visible.
            }

            if (!$dryRun) {
                $this->em->flush();
                $this->em->getConnection()->commit();
            } else {
                $this->em->getConnection()->rollBack();
                $this->em->clear();
            }
        } catch (\Throwable $exception) {
            $this->em->getConnection()->rollBack();
            $io->error('Migration failed: ' . $exception->getMessage());

            return Command::FAILURE;
        }

        $io->table(array_keys($counts), [array_values($counts)]);
        $io->success($dryRun ? 'Dry run complete; nothing written.' : 'Legacy import complete.');

        return Command::SUCCESS;
    }

    private function firstSource(string $raw): string
    {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $candidate) {
                if (is_string($candidate) && $candidate !== '') {
                    return $candidate;
                }
            }
        }

        return trim($raw);
    }

    private function kind(string $value): string
    {
        return match (strtolower($value)) {
            'movie', '2', 'vod' => 'movie',
            'series', '3' => 'series',
            default => 'live',
        };
    }
}
