<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Bouquet;
use App\Entity\BouquetItem;
use App\Entity\Category;
use App\Entity\Line;
use App\Entity\LineBouquet;
use App\Entity\Stream;
use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Imports lines, streams, categories and bouquets from an XUI.one database.
 *
 * Everything is introspected at runtime (tables/columns discovered), so
 * schema drift between XUI.one versions degrades into warnings instead of
 * hard failures.
 */
final class XuiImporter
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly XuiReader $reader,
    ) {
    }

    /**
     * @param array{host: string, port?: int, database: string, user: string, password: string} $config
     * @return array<string, mixed>
     */
    public function preview(Tenant $tenant, array $config): array
    {
        try {
            $pdo = $this->reader->connect($config);
        } catch (\Throwable $exception) {
            return ['ok' => false, 'error' => $exception->getMessage()];
        }

        $tables = $this->reader->tables($pdo);
        $warnings = [];

        $categories = $this->detectCategories($pdo, $tables, $warnings);
        $streams = $this->detectStreams($pdo, $tables, $warnings);
        $bouquets = $this->detectBouquets($pdo, $tables, $warnings);
        $users = $this->detectUsers($pdo, $tables, $warnings);

        $streamRows = $streams !== null ? $this->reader->rows($pdo, $streams) : [];
        $supported = 0;
        $unsupported = 0;
        $byKind = ['live' => 0, 'movie' => 0, 'series' => 0];
        foreach ($streamRows as $row) {
            $kind = $this->mapKind($row);
            $source = trim((string) ($row['stream_source'] ?? ''));
            if ($kind === null || $source === '' || !Stream::isSupportedSource($source)) {
                ++$unsupported;
                continue;
            }
            ++$supported;
            ++$byKind[$kind];
        }

        return [
            'ok' => true,
            'tables' => $tables,
            'detected' => [
                'categories' => $categories,
                'streams' => $streams,
                'bouquets' => $bouquets,
                'users' => $users,
            ],
            'counts' => [
                'categories' => $categories !== null ? $this->reader->count($pdo, $categories) : 0,
                'streams_total' => count($streamRows),
                'streams_supported' => $supported,
                'streams_unsupported_source' => $unsupported,
                'streams_by_kind' => $byKind,
                'bouquets' => $bouquets !== null ? $this->reader->count($pdo, $bouquets) : 0,
                'users' => $users !== null ? $this->reader->count($pdo, $users) : 0,
            ],
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array{host: string, port?: int, database: string, user: string, password: string} $config
     * @return array<string, mixed>
     */
    public function import(Tenant $tenant, array $config, bool $dryRun): array
    {
        $preview = $this->preview($tenant, $config);
        if (!$preview['ok']) {
            return $preview;
        }
        if ($dryRun) {
            $preview['dry_run'] = true;

            return $preview;
        }

        try {
            $pdo = $this->reader->connect($config);
        } catch (\Throwable $exception) {
            return ['ok' => false, 'error' => $exception->getMessage()];
        }

        $warnings = $preview['warnings'];
        $result = [
            'ok' => true,
            'dry_run' => false,
            'categories_created' => 0,
            'streams_created' => 0,
            'streams_skipped' => 0,
            'bouquets_created' => 0,
            'bouquet_items' => 0,
            'lines_created' => 0,
            'lines_skipped' => 0,
            'line_bouquets' => 0,
            'passwords_generated' => [],
            'warnings' => $warnings,
        ];

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            /** @var array<string, Category> $categoryMap source id => Category */
            $categoryMap = $this->importCategories($pdo, $tenant, $result);

            /** @var array<int, Stream> $streamMap source id => Stream */
            $streamMap = $this->importStreams($pdo, $tenant, $categoryMap, $result);

            /** @var array<int, Bouquet> $bouquetMap source id => Bouquet */
            $bouquetMap = $this->importBouquets($pdo, $tenant, $streamMap, $result);

            $this->importUsers($pdo, $tenant, $bouquetMap, $result);

            $this->em->flush();
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->em->clear();

            return ['ok' => false, 'error' => $exception->getMessage()];
        }

        return $result;
    }

    /**
     * @param list<string> $tables
     * @param list<string> $warnings
     */
    private function detectCategories(\PDO $pdo, array $tables, array &$warnings): ?string
    {
        $table = XuiReader::findTable($tables, ['categories', 'category_list', 'category']);
        if ($table !== null) {
            $columns = array_map(strtolower(...), $this->reader->columns($pdo, $table));
            if (!in_array('id', $columns, true)) {
                $warnings[] = sprintf('Table "%s" has no id column; categories will be skipped.', $table);
                $table = null;
            }
        }
        if ($table === null) {
            $warnings[] = 'Categories table not found (looked for "categories"/"category_list").';
        }

        return $table;
    }

    /**
     * @param list<string> $tables
     * @param list<string> $warnings
     */
    private function detectStreams(\PDO $pdo, array $tables, array &$warnings): ?string
    {
        $table = XuiReader::findTable($tables, ['streams']);
        if ($table !== null) {
            $columns = array_map(strtolower(...), $this->reader->columns($pdo, $table));
            foreach (['stream_display_name', 'stream_source'] as $required) {
                if (!in_array($required, $columns, true)) {
                    $warnings[] = sprintf('Streams table "%s" is missing column "%s".', $table, $required);
                }
            }
        } else {
            $warnings[] = 'Streams table not found.';
        }

        return $table;
    }

    /**
     * @param list<string> $tables
     * @param list<string> $warnings
     */
    private function detectBouquets(\PDO $pdo, array $tables, array &$warnings): ?string
    {
        $table = XuiReader::findTable($tables, ['bouquets']);
        if ($table === null) {
            $warnings[] = 'Bouquets table not found; bouquet import will be skipped.';
        }

        return $table;
    }

    /**
     * @param list<string> $tables
     * @param list<string> $warnings
     */
    private function detectUsers(\PDO $pdo, array $tables, array &$warnings): ?string
    {
        foreach (['users', 'lines', 'user'] as $candidate) {
            $table = XuiReader::findTable($tables, [$candidate]);
            if ($table === null) {
                continue;
            }
            $columns = array_map(strtolower(...), $this->reader->columns($pdo, $table));
            if (in_array('username', $columns, true) && in_array('password', $columns, true)) {
                return $table;
            }
        }

        $warnings[] = 'Users table (username + password) not found; line import will be skipped.';

        return null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function mapKind(array $row): ?string
    {
        $type = strtolower(trim((string) ($row['type'] ?? $row['stream_type'] ?? '')));

        return match ($type) {
            'live', 'radio' => 'live',
            'movie', 'vod' => 'movie',
            'series' => 'series',
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, Category>
     */
    private function importCategories(\PDO $pdo, Tenant $tenant, array &$result): array
    {
        $table = $this->detectCategories($pdo, $this->reader->tables($pdo), $result['warnings']);
        $map = [];
        if ($table === null) {
            return $map;
        }

        $existing = [];
        foreach ($this->em->getRepository(Category::class)->findBy(['tenant' => $tenant]) as $category) {
            $existing[strtolower($category->name())] = $category;
        }

        foreach ($this->reader->rows($pdo, $table) as $row) {
            $sourceId = (string) ($row['id'] ?? '');
            $name = trim((string) ($row['category_name'] ?? $row['name'] ?? $row['category_title'] ?? ''));
            if ($sourceId === '' || $name === '') {
                continue;
            }

            $key = strtolower($name);
            if (isset($existing[$key])) {
                $map[$sourceId] = $existing[$key];
                continue;
            }

            $kind = 'live';
            $rawType = $row['type'] ?? null;
            if (is_string($rawType) && in_array(strtolower($rawType), ['live', 'movie', 'series'], true)) {
                $kind = strtolower($rawType);
            }

            $category = new Category($tenant, mb_substr($name, 0, 120), $kind, (int) ($row['position'] ?? 0));
            $this->em->persist($category);
            $existing[$key] = $category;
            $map[$sourceId] = $category;
            ++$result['categories_created'];
        }

        return $map;
    }

    /**
     * @param array<string, Category> $categoryMap
     * @param array<string, mixed> $result
     * @return array<int, Stream>
     */
    private function importStreams(\PDO $pdo, Tenant $tenant, array $categoryMap, array &$result): array
    {
        $table = $this->detectStreams($pdo, $this->reader->tables($pdo), $result['warnings']);
        $map = [];
        if ($table === null) {
            return $map;
        }

        $existingByXtreamId = [];
        $existingBySource = [];
        foreach ($this->em->getRepository(Stream::class)->findBy(['tenant' => $tenant]) as $stream) {
            $existingByXtreamId[$stream->xtreamId()] = $stream;
            $existingBySource[$stream->sourceUrl()] = $stream;
        }

        foreach ($this->reader->rows($pdo, $table) as $row) {
            $kind = $this->mapKind($row);
            $source = trim((string) ($row['stream_source'] ?? ''));
            $name = trim((string) ($row['stream_display_name'] ?? ''));

            if ($kind === null || $name === '' || $source === '' || !Stream::isSupportedSource($source)) {
                ++$result['streams_skipped'];
                continue;
            }

            $sourceId = (int) ($row['id'] ?? 0);
            if ($sourceId > 0 && isset($existingByXtreamId[$sourceId])) {
                $map[$sourceId] = $existingByXtreamId[$sourceId];
                continue;
            }
            if (isset($existingBySource[$source])) {
                if ($sourceId > 0) {
                    $map[$sourceId] = $existingBySource[$source];
                }
                continue;
            }

            $stream = new Stream($tenant, mb_substr($name, 0, 255), $kind, $source);
            if ($sourceId > 0) {
                $stream->setXtreamId($sourceId);
            }

            $cover = trim((string) ($row['stream_icon'] ?? ''));
            $description = trim((string) ($row['notes'] ?? ''));
            if ($cover !== '' || $description !== '') {
                $stream->setMetadata(
                    $description !== '' ? mb_substr($description, 0, 2000) : null,
                    $cover !== '' ? $cover : null,
                    null,
                    null,
                );
            }

            $categoryId = (string) ($row['category_id'] ?? '');
            if ($categoryId !== '' && isset($categoryMap[$categoryId])) {
                $stream->setCategory($categoryMap[$categoryId]);
            }

            $this->em->persist($stream);
            if ($sourceId > 0) {
                $existingByXtreamId[$sourceId] = $stream;
            }
            $existingBySource[$source] = $stream;
            $map[$sourceId > 0 ? $sourceId : count($map) + 1] = $stream;
            ++$result['streams_created'];
        }

        return $map;
    }

    /**
     * @param array<int, Stream> $streamMap
     * @param array<string, mixed> $result
     * @return array<int, Bouquet>
     */
    private function importBouquets(\PDO $pdo, Tenant $tenant, array $streamMap, array &$result): array
    {
        $table = $this->detectBouquets($pdo, $this->reader->tables($pdo), $result['warnings']);
        $map = [];
        if ($table === null) {
            return $map;
        }

        $existing = [];
        foreach ($this->em->getRepository(Bouquet::class)->findBy(['tenant' => $tenant]) as $bouquet) {
            $existing[strtolower($bouquet->name())] = $bouquet;
        }

        foreach ($this->reader->rows($pdo, $table) as $row) {
            $sourceId = (int) ($row['id'] ?? 0);
            $name = trim((string) ($row['bouquet_name'] ?? $row['name'] ?? ''));
            if ($sourceId <= 0 || $name === '') {
                continue;
            }

            $key = strtolower($name);
            if (isset($existing[$key])) {
                $bouquet = $existing[$key];
            } else {
                $bouquet = new Bouquet($tenant, mb_substr($name, 0, 160));
                $this->em->persist($bouquet);
                $existing[$key] = $bouquet;
                ++$result['bouquets_created'];
            }
            $map[$sourceId] = $bouquet;

            $channels = (string) ($row['bouquet_channels'] ?? '');
            $position = 0;
            foreach (preg_split('/[,\s]+/', $channels) ?: [] as $token) {
                $streamId = (int) $token;
                if ($streamId <= 0 || !isset($streamMap[$streamId])) {
                    continue;
                }
                $already = $this->em->getRepository(BouquetItem::class)->findOneBy([
                    'bouquet' => $bouquet,
                    'stream' => $streamMap[$streamId],
                ]);
                if ($already !== null) {
                    continue;
                }
                $this->em->persist(new BouquetItem($bouquet, $streamMap[$streamId], $position++));
                ++$result['bouquet_items'];
            }
        }

        return $map;
    }

    /**
     * @param array<int, Bouquet> $bouquetMap
     * @param array<string, mixed> $result
     */
    private function importUsers(\PDO $pdo, Tenant $tenant, array $bouquetMap, array &$result): void
    {
        $table = $this->detectUsers($pdo, $this->reader->tables($pdo), $result['warnings']);
        if ($table === null) {
            return;
        }

        $existing = [];
        foreach ($this->em->getRepository(Line::class)->findBy(['tenant' => $tenant]) as $line) {
            $existing[$line->username()] = $line;
        }

        foreach ($this->reader->rows($pdo, $table) as $row) {
            $username = trim((string) ($row['username'] ?? ''));
            if ($username === '' || isset($existing[$username])) {
                ++$result['lines_skipped'];
                continue;
            }

            $password = (string) ($row['password'] ?? '');
            if ($password === '') {
                $password = bin2hex(random_bytes(8));
                $result['passwords_generated'][] = ['username' => $username, 'password' => $password];
            }

            $maxConnections = (int) ($row['max_connections'] ?? 1);
            if ($maxConnections < 1 || $maxConnections > 100) {
                $maxConnections = max(1, min(100, $maxConnections));
            }

            $line = new Line($tenant, mb_substr($username, 0, 64), password_hash($password, PASSWORD_ARGON2ID), $maxConnections);

            $expRaw = $row['exp_date'] ?? null;
            if ($expRaw !== null && $expRaw !== '' && $expRaw !== '0') {
                $timestamp = is_numeric($expRaw) ? (int) $expRaw : strtotime((string) $expRaw);
                if ($timestamp !== false && $timestamp > 0) {
                    $line->setExpiresAt((new \DateTimeImmutable())->setTimestamp($timestamp));
                }
            }

            $lowerRow = array_change_key_case($row, CASE_LOWER);
            if (array_key_exists('enabled', $lowerRow)) {
                $line->setEnabled(in_array(strtolower((string) $lowerRow['enabled']), ['1', 'true', 'yes'], true));
            }

            $this->em->persist($line);
            $existing[$username] = $line;
            ++$result['lines_created'];

            $bouquets = (string) ($row['bouquet'] ?? $row['bouquets'] ?? '');
            foreach (preg_split('/[,\s]+/', $bouquets) ?: [] as $token) {
                $bouquetId = (int) $token;
                if ($bouquetId <= 0 || !isset($bouquetMap[$bouquetId])) {
                    continue;
                }
                $this->em->persist(new LineBouquet($line, $bouquetMap[$bouquetId]));
                ++$result['line_bouquets'];
            }
        }
    }
}
