<?php

declare(strict_types=1);

namespace App\Site\Database;

use App\Site\SiteException;
use NeoPHP\Component\Database\Contract\DriverInterface;
use PDO;
use PDOException;
use Throwable;

/** An open connection to the database of a site. Built by SiteDatabaseFactory. */
final class SiteDatabase
{
    public const PAGE_SIZE = 50;

    private const MAX_ROWS = 200;

    private const MAX_CELL = 300;

    private const MAX_SECONDS = 15;

    private const READ_QUERY = '/^\s*(?:select|show|explain|describe|desc|with|values|pragma)\b/i';

    public function __construct(
        private readonly PDO $pdo,
        private readonly DriverInterface $driver,
        /** Name of the database, or file for SQLite. */
        public readonly string $name,
        public readonly string $server,
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->limitTime();
    }

    public function type(): string
    {
        return match ($this->driver->getName()) {
            'mysql' => 'MySQL / MariaDB',
            'pgsql' => 'PostgreSQL',
            default => 'SQLite',
        };
    }

    /** @return list<string> */
    public function tables(): array
    {
        return $this->guard(fn (): array => $this->pdo->query(match ($this->driver->getName()) {
            'mysql' => 'SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name',
            'pgsql' => 'SELECT table_name FROM information_schema.tables WHERE table_schema = current_schema() ORDER BY table_name',
            default => "SELECT name FROM sqlite_master WHERE type IN ('table', 'view') AND name NOT LIKE 'sqlite_%' ORDER BY name",
        })->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Columns of a table returned by tables(). @return list<array{name: string, type: string, nullable: bool}> */
    public function columns(string $table): array
    {
        return $this->guard(function () use ($table): array {
            if ($this->driver->getName() === 'sqlite') {
                $rows = $this->pdo->query('PRAGMA table_info(' . $this->driver->quoteIdentifier($table) . ')')->fetchAll(PDO::FETCH_ASSOC);

                return array_map(static fn (array $row): array => [
                    'name' => (string) $row['name'],
                    'type' => (string) $row['type'],
                    'nullable' => !$row['notnull'] && !$row['pk'],
                ], $rows);
            }

            $statement = $this->pdo->prepare(sprintf(
                'SELECT column_name, %s, is_nullable FROM information_schema.columns WHERE table_schema = %s AND table_name = ? ORDER BY ordinal_position',
                $this->driver->getName() === 'mysql' ? 'column_type' : 'data_type',
                $this->driver->getName() === 'mysql' ? 'DATABASE()' : 'current_schema()',
            ));
            $statement->execute([$table]);

            return array_map(static fn (array $row): array => [
                'name' => (string) $row[0],
                'type' => (string) $row[1],
                'nullable' => $row[2] === 'YES',
            ], $statement->fetchAll(PDO::FETCH_NUM));
        });
    }

    /** One page of a table returned by tables(); one more row than displayed tells if there is a next page. */
    public function rows(string $table, int $page): QueryResult
    {
        $sql = sprintf(
            'SELECT * FROM %s LIMIT %d OFFSET %d',
            $this->driver->quoteIdentifier($table),
            self::PAGE_SIZE + 1,
            self::PAGE_SIZE * (max(1, $page) - 1),
        );

        return $this->guard(fn (): QueryResult => $this->fetch($sql, self::PAGE_SIZE));
    }

    /** Without $write, the server itself refuses any change. */
    public function query(string $sql, bool $write): QueryResult
    {
        if (!$write) {
            if (preg_match(self::READ_QUERY, $sql) !== 1) {
                throw new SiteException('Cette requête modifie la base : coche « Autoriser les modifications » pour la lancer.');
            }

            $this->guard(fn () => $this->pdo->exec(match ($this->driver->getName()) {
                'mysql' => 'SET SESSION TRANSACTION READ ONLY',
                'pgsql' => 'SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY',
                default => 'PRAGMA query_only = ON',
            }));
        }

        return $this->guard(fn (): QueryResult => $this->fetch($sql, self::MAX_ROWS));
    }

    private function fetch(string $sql, int $limit): QueryResult
    {
        if ($this->driver->getName() === 'mysql') {
            // Rows are read one by one: a large table does not fill the memory
            $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        }

        $statement = $this->pdo->query($sql);

        if ($statement->columnCount() === 0) {
            return new QueryResult([], [], false, $statement->rowCount());
        }

        $columns = [];

        for ($index = 0; $index < $statement->columnCount(); $index++) {
            $columns[] = (string) ($statement->getColumnMeta($index)['name'] ?? $index + 1);
        }

        $rows = [];

        while (count($rows) <= $limit && ($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            $rows[] = array_map($this->cell(...), $row);
        }

        $more = count($rows) > $limit;

        return new QueryResult($columns, array_slice($rows, 0, $limit), $more, 0);
    }

    private function cell(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_resource($value)) {
            return '(binaire)';
        }

        $value = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;

        if (!mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            return sprintf('(binaire, %d octets)', strlen($value));
        }

        return mb_strlen($value) > self::MAX_CELL ? mb_substr($value, 0, self::MAX_CELL) . '…' : $value;
    }

    private function limitTime(): void
    {
        $statements = match ($this->driver->getName()) {
            // MariaDB, then MySQL: each one refuses the variable of the other
            'mysql' => ['SET SESSION max_statement_time = ' . self::MAX_SECONDS, 'SET SESSION max_execution_time = ' . self::MAX_SECONDS * 1000],
            'pgsql' => ['SET statement_timeout = ' . self::MAX_SECONDS * 1000],
            default => [],
        };

        foreach ($statements as $statement) {
            try {
                $this->pdo->exec($statement);
            } catch (PDOException) {
            }
        }
    }

    /**
     * @template T
     *
     * @param callable(): T $action
     *
     * @return T
     */
    private function guard(callable $action): mixed
    {
        try {
            return $action();
        } catch (SiteException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new SiteException('Erreur de la base : ' . $exception->getMessage(), 0, $exception);
        }
    }
}
