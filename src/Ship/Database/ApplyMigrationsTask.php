<?php

declare(strict_types=1);

namespace App\Ship\Database;

use PDOException;
use RuntimeException;

final class ApplyMigrationsTask
{
    public function __construct(
        private readonly SchemaRepository $schema,
        private readonly SchemaScript $schemaScript,
    ) {
    }

    /**
     * @param list<MigrationFile> $files
     * @return list<string>
     */
    public function run(array $files): array
    {
        $this->schema->ensureMigrationsTable();

        return $this->applyPending($files);
    }

    /**
     * @param list<MigrationFile> $files
     * @return list<string>
     */
    private function applyPending(array $files): array
    {
        $appliedNames = $this->schema->findAppliedNames();
        $fileNames = array_map(static fn(MigrationFile $file): string => $file->name, $files);
        foreach ($appliedNames as $appliedName) {
            if (!in_array($appliedName, $fileNames, true)) {
                throw new RuntimeException("migration $appliedName was applied but its file is missing");
            }
        }

        $pendingFiles = array_values(array_filter(
            $files,
            static fn(MigrationFile $file): bool => !in_array($file->name, $appliedNames, true),
        ));
        if ($pendingFiles === []) {
            return [];
        }

        $batch = $this->schema->nextBatchNumber();
        $newlyApplied = [];
        foreach ($pendingFiles as $file) {
            $this->applyFile($file);
            $this->schema->recordApplied($file->name, $batch);
            $newlyApplied[] = $file->name;
        }

        return $newlyApplied;
    }

    private function applyFile(MigrationFile $file): void
    {
        try {
            foreach ($this->schemaScript->splitStatements($file->upSql) as $statement) {
                $this->schema->execute($statement);
            }
        } catch (PDOException $exception) {
            throw new RuntimeException("migration $file->name failed: {$exception->getMessage()}", 0, $exception);
        }
    }
}
