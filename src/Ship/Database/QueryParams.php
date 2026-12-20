<?php

declare(strict_types=1);

namespace App\Ship\Database;

use PDO;
use PDOStatement;

final class QueryParams
{
    /**
     * @param list<int|float|string|bool|null> $params
     */
    public static function bind(PDOStatement $statement, array $params): void
    {
        foreach ($params as $index => $value) {
            $statement->bindValue($index + 1, $value, self::resolveType($value));
        }
    }

    private static function resolveType(int|float|string|bool|null $value): int
    {
        return match (true) {
            is_int($value) => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            $value === null => PDO::PARAM_NULL,
            default => PDO::PARAM_STR,
        };
    }
}
