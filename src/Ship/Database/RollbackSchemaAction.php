<?php

declare(strict_types=1);

namespace App\Ship\Database;

use PDOException;
use RuntimeException;

final class RollbackSchemaAction
{
    public function __construct(
        private readonly SchemaRepository $schema,
        private readonly SchemaScript $schemaScript,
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

        return $this->lock->run(fn(): array => $this->rollBackLastBatch($files));
    }

    /**
     * @param list<MigrationFile> $files
     * @return list<string>
     */
    private function rollBackLastBatch(array $files): array
    {
        $this->schema->ensureMigrationsTable();

        $filesByName = [];
        foreach ($files as $file) {
            $filesByName[$file->name] = $file;
        }

        $names = $this->schema->findLastBatchNames();
        foreach ($names as $name) {
            if (!isset($filesByName[$name])) {
                throw new RuntimeException("migration $name is applied but its file is missing");
            }
        }

        foreach ($names as $name) {
            $this->undoFile($filesByName[$name]);
            $this->schema->deleteApplied($name);
        }

        return $names;
    }

    private function undoFile(MigrationFile $file): void
    {
        try {
            foreach ($this->schemaScript->splitStatements($file->downSql) as $statement) {
                $this->schema->execute($statement);
            }
        } catch (PDOException $exception) {
            throw new RuntimeException("rollback of $file->name failed: {$exception->getMessage()}", 0, $exception);
        }
    }
}
