<?php

declare(strict_types=1);

namespace App\Ship\Database;

use App\Ship\Paths;
use RuntimeException;

final class MigrationDirectory
{
    public function __construct(
        private readonly Paths $paths,
        private readonly SchemaScript $schemaScript,
    ) {
    }

    /**
     * @return list<MigrationFile>
     */
    public function loadAll(): array
    {
        $path = $this->paths->getMigrationsDirectory();
        $entries = is_dir($path) ? scandir($path) : false;
        if ($entries === false) {
            throw new RuntimeException("cannot read $path");
        }

        $upNames = [];
        $downNames = [];
        $prefixes = [];
        foreach ($entries as $entry) {
            if (!is_file("$path/$entry")) {
                continue;
            }

            // Matches a down file name: "0001_create_tables.down.sql" -> "0001_create_tables"
            if (preg_match('/^(\d{4}_[a-z0-9_]+)\.down\.sql\z/', $entry, $matches) === 1) {
                $downNames[$matches[1]] = $entry;

                continue;
            }

            // Matches an up file name: "0001_create_tables.sql" -> prefix "0001"
            if (preg_match('/^(\d{4})_[a-z0-9_]+\.sql\z/', $entry, $matches) !== 1) {
                continue;
            }

            if (isset($prefixes[$matches[1]])) {
                throw new RuntimeException("duplicate migration number $matches[1] in $path");
            }

            $prefixes[$matches[1]] = true;
            $upNames[substr($entry, 0, -4)] = $entry;
        }

        if ($upNames === [] && $downNames === []) {
            throw new RuntimeException("no migration files in $path");
        }

        foreach (array_keys($downNames) as $baseName) {
            if (!isset($upNames[$baseName])) {
                throw new RuntimeException("down file $downNames[$baseName] has no migration file");
            }
        }

        ksort($upNames);

        $files = [];
        foreach ($upNames as $baseName => $upName) {
            if (!isset($downNames[$baseName])) {
                throw new RuntimeException("migration $upName has no down file");
            }

            $files[] = new MigrationFile(
                $upName,
                $this->readSqlFile($path, $upName),
                $this->readSqlFile($path, $downNames[$baseName]),
            );
        }

        return $files;
    }

    private function readSqlFile(string $directory, string $fileName): string
    {
        $path = "$directory/$fileName";
        $sql = is_readable($path) ? file_get_contents($path) : false;
        if ($sql === false) {
            throw new RuntimeException("cannot read $path");
        }

        if ($this->schemaScript->splitStatements($sql) === []) {
            throw new RuntimeException("migration file $fileName has no statements");
        }

        return $sql;
    }
}
