<?php

declare(strict_types=1);

namespace App\Ship\Database;

final class SchemaScript
{
    /**
     * @param string $sql
     * @return list<string>
     */
    public function splitStatements(string $sql): array
    {
        $statements = [];
        foreach (explode(';', $sql) as $part) {
            if (!$this->hasCode($part)) {
                continue;
            }

            $statements[] = trim($part);
        }

        return $statements;
    }

    // Only "--" line comments count as comments, not "#" or "/* */". A ";" inside a comment still splits the statement.
    private function hasCode(string $part): bool
    {
        $codeLines = array_filter(
            explode("\n", $part),
            static fn(string $line): bool => !str_starts_with(trim($line), '--'),
        );

        return trim(implode("\n", $codeLines)) !== '';
    }
}
