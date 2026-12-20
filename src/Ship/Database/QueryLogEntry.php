<?php

declare(strict_types=1);

namespace App\Ship\Database;

final readonly class QueryLogEntry
{
    /**
     * @param list<int|float|string|bool|null> $params
     */
    public function __construct(
        public string $sql,
        public array $params,
        public float $milliseconds,
        public int $rowCount,
        public string $caller,
    ) {
    }
}
