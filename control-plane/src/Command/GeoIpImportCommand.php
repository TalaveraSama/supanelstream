<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:geoip:import', description: 'Import DB-IP Lite country and ASN CSV.gz files.')]
final class GeoIpImportCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $month = gmdate('Y-m');
        $this->addOption(
            'country',
            null,
            InputOption::VALUE_REQUIRED,
            'Country CSV.gz path or URL',
            'https://download.db-ip.com/free/dbip-country-lite-' . $month . '.csv.gz'
        )->addOption(
            'asn',
            null,
            InputOption::VALUE_REQUIRED,
            'ASN CSV.gz path or URL',
            'https://download.db-ip.com/free/dbip-asn-lite-' . $month . '.csv.gz'
        )->addOption('chunk', null, InputOption::VALUE_REQUIRED, 'Rows per insert', '1000');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach (['country' => (string) $input->getOption('country'), 'asn' => (string) $input->getOption('asn')] as $kind => $source) {
            $path = $this->localPath($source);
            $handle = gzopen($path, 'rb');
            if ($handle === false) {
                $output->writeln(sprintf('<error>Cannot open %s</error>', $path));

                return Command::FAILURE;
            }

            $this->connection->executeStatement('DELETE FROM geoip_ranges WHERE kind = ?', [$kind]);
            $chunk = max(100, min(5000, (int) $input->getOption('chunk')));
            $rows = [];
            $total = 0;
            while (($line = gzgets($handle)) !== false) {
                $columns = str_getcsv(trim($line));
                if (count($columns) < 3 || str_contains($columns[0], ':')) {
                    continue;
                }
                $start = ip2long($columns[0]);
                $end = ip2long($columns[1]);
                if ($start === false || $end === false) {
                    continue;
                }
                $value = trim($columns[2]);
                $label = $kind === 'asn' && isset($columns[3]) ? trim($columns[3]) : null;
                $rows[] = [(int) sprintf('%u', $start), (int) sprintf('%u', $end), $value, $label];
                if (count($rows) >= $chunk) {
                    $this->insert($rows, $kind);
                    $total += count($rows);
                    $rows = [];
                }
            }
            if ($rows !== []) {
                $this->insert($rows, $kind);
                $total += count($rows);
            }
            gzclose($handle);
            $output->writeln(sprintf('%s imported: %d ranges', $kind, $total));
        }

        return Command::SUCCESS;
    }

    /**
     * @param list<array{0:int,1:int,2:string,3:?string}> $rows
     */
    private function insert(array $rows, string $kind): void
    {
        $values = [];
        $params = [];
        foreach ($rows as $row) {
            $values[] = '(?, ?, ?, ?, ?)';
            array_push($params, $kind, $row[0], $row[1], $row[2], $row[3]);
        }
        $sql = 'INSERT INTO geoip_ranges (kind, start_ip, end_ip, value, label) VALUES ';
        $this->connection->executeStatement($sql . implode(', ', $values), $params);
    }

    private function localPath(string $source): string
    {
        if (str_starts_with($source, 'http://') || str_starts_with($source, 'https://')) {
            $target = sys_get_temp_dir() . '/geoip-' . basename(parse_url($source, PHP_URL_PATH) ?? 'data.csv.gz');
            if (!is_file($target)) {
                $data = file_get_contents($source);
                if ($data === false) {
                    throw new \RuntimeException('Cannot download ' . $source);
                }
                file_put_contents($target, $data);
            }

            return $target;
        }

        return $source;
    }
}
