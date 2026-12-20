<?php

declare(strict_types=1);

namespace App\Ship\Database;


final class MigrateSchemaAction
{
    public function __construct(
        private readonly ApplyMigrationsTask $applyMigrations,
        private readonly MigrationDirectory $migrationDirectory,
        private readonly MigrationLockTask $lock,
    ) {
    }

    /**
     * @return list<string>
     */
    public function run(): array
    {
        $files = $this->migrationDirectory->loadAll();

        return $this->lock->run(fn(): array => $this->applyMigrations->run($files));
    }
}
