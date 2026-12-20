<?php

declare(strict_types=1);

namespace App\Ship\Database;

use PDO;
use PDOStatement;

final class Database
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly QueryLog $queryLog,
    ) {
    }

    /**
     * @param string $sql
     * @param list<int|float|string|bool|null> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->run($sql, $params, static fn(PDOStatement $statement): QueryOutcome => QueryOutcome::fromRows(array_values($statement->fetchAll())))->result;
    }

    /**
     * @param string $sql
     * @param list<int|float|string|bool|null> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params, static function (PDOStatement $statement): QueryOutcome {
            $row = $statement->fetch();
            if ($row === false) {
                return QueryOutcome::fromNoRow();
            }

            return QueryOutcome::fromSingleRow($row);
        })->result;
    }

    /**
     * @param string $sql
     * @param list<int|float|string|bool|null> $params
     * @return int|float|string|null
     */
    public function fetchColumn(string $sql, array $params = []): int|float|string|null
    {
        return $this->run($sql, $params, static function (PDOStatement $statement): QueryOutcome {
            $row = $statement->fetch(PDO::FETCH_NUM);
            if ($row === false) {
                return QueryOutcome::fromNoRow();
            }

            return QueryOutcome::fromSingleValue($row[0]);
        })->result;
    }

    /**
     * @param string $sql
     * @param list<int|float|string|bool|null> $params
     * @return int
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params, static fn(PDOStatement $statement): QueryOutcome => QueryOutcome::fromAffectedCount($statement->rowCount()))->result;
    }

    /**
     * @template T of array<mixed>|int|float|string|null
     * @param string $sql
     * @param list<int|float|string|bool|null> $params
     * @param callable(PDOStatement): QueryOutcome<T> $read
     * @return QueryOutcome<T>
     */
    private function run(string $sql, array $params, callable $read): QueryOutcome
    {
        $caller = $this->findCaller();
        $rowCount = 0;
        $start = hrtime(true);

        try {
            $statement = $this->pdo->prepare($sql);
            foreach ($params as $index => $value) {
                $statement->bindValue($index + 1, $value, $this->resolveParamType($value));
            }

            $statement->execute();
            $outcome = $read($statement);
            $rowCount = $outcome->rowCount;

            return $outcome;
        } finally {
            $this->queryLog->record(new QueryLogEntry(
                sql: $sql,
                params: $params,
                milliseconds: (hrtime(true) - $start) / 1_000_000,
                rowCount: $rowCount,
                caller: $caller,
            ));
        }
    }

    private function resolveParamType(int|float|string|bool|null $value): int
    {
        return match (true) {
            is_int($value) => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            $value === null => PDO::PARAM_NULL,
            default => PDO::PARAM_STR,
        };
    }

    private function findCaller(): string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $class = $frame['class'] ?? null;
            if ($class === self::class) {
                continue;
            }

            return $class === null ? $frame['function'] : "$class::{$frame['function']}";
        }

        return 'unknown';
    }
}
