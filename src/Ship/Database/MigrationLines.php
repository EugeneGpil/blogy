<?php

declare(strict_types=1);

namespace App\Ship\Database;

final class MigrationLines
{
    /**
     * @param list<string> $names
     * @return list<string>
     */
    public function describeApplied(array $names): array
    {
        if ($names === []) {
            return ['nothing to migrate'];
        }

        return array_map(static fn(string $name): string => "migrated $name", $names);
    }

    /**
     * @param list<string> $tables
     * @return list<string>
     */
    public function describeDropped(array $tables): array
    {
        return array_map(static fn(string $table): string => "dropped $table", $tables);
    }

    /**
     * @param list<string> $names
     * @return list<string>
     */
    public function describeRolledBack(array $names): array
    {
        if ($names === []) {
            return ['nothing to roll back'];
        }

        return array_map(static fn(string $name): string => "rolled back $name", $names);
    }
}
