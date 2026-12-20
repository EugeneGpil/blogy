<?php

declare(strict_types=1);

namespace App\Ship\Database;

final class RecordingQueryLog implements QueryLog
{
    /** @var list<QueryLogEntry> */
    private array $entries = [];

    public function record(QueryLogEntry $entry): void
    {
        $this->entries[] = $entry;
    }

    public function entries(): array
    {
        return $this->entries;
    }
}
