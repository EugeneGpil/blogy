<?php

declare(strict_types=1);

namespace App\Ship\Database;

final class QueryCaller
{
    public static function find(string $skippedClass): string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $class = $frame['class'] ?? null;
            if ($class === self::class || $class === $skippedClass) {
                continue;
            }

            return $class === null ? $frame['function'] : "$class::{$frame['function']}";
        }

        return 'unknown';
    }
}
