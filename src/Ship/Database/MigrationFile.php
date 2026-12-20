<?php

declare(strict_types=1);

namespace App\Ship\Database;

final readonly class MigrationFile
{
    public function __construct(
        public string $name,
        public string $upSql,
        public string $downSql,
    ) {
    }
}
