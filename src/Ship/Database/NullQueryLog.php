<?php

declare(strict_types=1);

namespace App\Ship\Database;

final class NullQueryLog implements QueryLog
{
    public function record(QueryLogEntry $entry): void
    {
    }

    public function entries(): array
    {
        return [];
    }
}
