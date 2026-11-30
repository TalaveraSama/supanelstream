<?php

declare(strict_types=1);

namespace App\Service;

/**
 * Read-only introspection of a source XUI.one (Xtream-family) MySQL database.
 *
 * The importer is schema-agnostic: it discovers tables/columns at runtime and
 * maps whatever exists, reporting warnings for anything missing.
 */
final class XuiReader
{
    /**
     * @param array{host: string, port?: int, database: string, user: string, password: string} $config
     */
    public function connect(array $config): \PDO
    {
        $port = (int) ($config['port'] ?? 3306);
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'],
            $port > 0 ? $port : 3306,
            $config['database'],
        );

        $pdo = new \PDO($dsn, $config['user'], $config['password'], [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_TIMEOUT => 10,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);

        return $pdo;
    }

    /**
     * @param array{host: string, port?: int, database: string, user: string, password: string} $config
     * @return array{ok: bool, version: string|null, error: string|null, tables: list<string>}
     */
    public function ping(array $config): array
    {
        try {
            $pdo = $this->connect($config);
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

            return ['ok' => true, 'version' => $version, 'error' => null, 'tables' => $this->tables($pdo)];
        } catch (\Throwable $exception) {
            return ['ok' => false, 'version' => null, 'error' => $exception->getMessage(), 'tables' => []];
        }
    }

    /**
     * @return list<string>
     */
    public function tables(\PDO $pdo): array
    {
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);

        return array_values(array_map(strval(...), $tables));
    }

    /**
     * @return list<string>
     */
    public function columns(\PDO $pdo, string $table): array
    {
        if (!self::validIdentifier($table)) {
            return [];
        }

        $stmt = $pdo->query('SHOW COLUMNS FROM `' . $table . '`');
        $columns = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $columns[] = (string) ($row['Field'] ?? '');
        }

        return $columns;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(\PDO $pdo, string $table, ?int $limit = null): array
    {
        if (!self::validIdentifier($table)) {
            return [];
        }

        $sql = 'SELECT * FROM `' . $table . '`';
        if ($limit !== null && $limit > 0) {
            $sql .= ' LIMIT ' . $limit;
        }

        return $pdo->query($sql)->fetchAll();
    }

    public function count(\PDO $pdo, string $table): int
    {
        if (!self::validIdentifier($table)) {
            return 0;
        }

        return (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    }

    public static function validIdentifier(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_]+$/', $name);
    }

    /**
     * Case-insensitive exact table lookup among candidates.
     *
     * @param list<string> $tables
     * @param list<string> $candidates
     */
    public static function findTable(array $tables, array $candidates): ?string
    {
        $lower = array_map(strtolower(...), $tables);
        foreach ($candidates as $candidate) {
            $pos = array_search(strtolower($candidate), $lower, true);
            if ($pos !== false) {
                return $tables[$pos];
            }
        }

        return null;
    }
}
