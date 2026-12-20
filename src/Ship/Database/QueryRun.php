<?php

declare(strict_types=1);

namespace App\Ship\Database;

final readonly class QueryRun
{
    private int $startNanoseconds;

    /**
     * @param string $sql
     * @param list<int|float|string|bool|null> $params
     * @param string $caller
     */
    public function __construct(
        private readonly string $sql,
        private readonly array $params,
        private readonly string $caller,
    ) {
        $this->startNanoseconds = hrtime(true);
    }

    public function finish(int $rowCount): QueryLogEntry
    {
        return new QueryLogEntry(
            sql: $this->sql,
            params: $this->params,
            milliseconds: (hrtime(true) - $this->startNanoseconds) / 1_000_000,
            rowCount: $rowCount,
            caller: $this->caller,
        );
    }
}
