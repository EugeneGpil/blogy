<?php

declare(strict_types=1);

namespace App\Ship\Database;

use PDOStatement;

final class PreparedQuery
{
    public function __construct(
        private readonly PDOStatement $statement,
        private readonly string $sql,
        private readonly QueryLog $queryLog,
    ) {
    }

    /**
     * @param list<int|float|string|bool|null> $params
     * @return int
     */
    public function execute(array $params = []): int
    {
        $queryRun = new QueryRun($this->sql, $params, QueryCaller::find(self::class));
        $rowCount = 0;

        try {
            QueryParams::bind($this->statement, $params);
            $this->statement->execute();
            $rowCount = $this->statement->rowCount();

            return $rowCount;
        } finally {
            $this->queryLog->record($queryRun->finish($rowCount));
        }
    }
}
