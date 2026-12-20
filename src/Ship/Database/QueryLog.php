<?php

declare(strict_types=1);

namespace App\Ship\Database;

interface QueryLog
{
    public function record(QueryLogEntry $entry): void;

    /**
     * @return list<QueryLogEntry>
     */
    public function entries(): array;
}
