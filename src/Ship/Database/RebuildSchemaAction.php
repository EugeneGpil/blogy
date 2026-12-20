<?php

declare(strict_types=1);

namespace App\Ship\Database;


final class RebuildSchemaAction
{
    public function __construct(
        private readonly SchemaRepository $schema,
        private readonly ApplyMigrationsTask $applyMigrations,
        private readonly MigrationDirectory $migrationDirectory,
        private readonly MigrationLockTask $lock,
    ) {
    }

    public function run(): RebuildResult
    {
        $files = $this->migrationDirectory->loadAll();

        return $this->lock->run(fn(): RebuildResult => $this->dropAndApply($files));
    }

    /**
     * @param list<MigrationFile> $files
     */
    private function dropAndApply(array $files): RebuildResult
    {
        $existingTables = $this->schema->findTableNames();
        $this->schema->dropTables($existingTables);

        return new RebuildResult($existingTables, $this->applyMigrations->run($files));
    }
}
