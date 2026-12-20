<?php

declare(strict_types=1);

namespace App\Ship\Database;

final readonly class RebuildResult
{
    /**
     * @param list<string> $droppedTables
     * @param list<string> $appliedNames
     */
    public function __construct(
        public array $droppedTables,
        public array $appliedNames,
    ) {
    }
}
