<?php

declare(strict_types=1);

namespace App\Ship\Database;

use Closure;
use LogicException;
use PDO;
use PDOStatement;
use Throwable;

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

    public function prepare(string $sql): PreparedQuery
    {
        return new PreparedQuery($this->pdo->prepare($sql), $sql, $this->queryLog);
    }

    public function lastInsertId(): int
    {
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * @template T
     * @param Closure(self): T $work
     * @return T
     */
    public function transaction(Closure $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException('a transaction is already open');
        }

        $this->pdo->beginTransaction();
        try {
            $result = $work($this);
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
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
        $queryRun = new QueryRun($sql, $params, QueryCaller::find(self::class));
        $rowCount = 0;

        try {
            $statement = $this->pdo->prepare($sql);
            QueryParams::bind($statement, $params);
            $statement->execute();
            $outcome = $read($statement);
            $rowCount = $outcome->rowCount;

            return $outcome;
        } finally {
            $this->queryLog->record($queryRun->finish($rowCount));
        }
    }
}
