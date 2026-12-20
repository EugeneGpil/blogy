<?php

declare(strict_types=1);

namespace App\Command;

use App\Models\SeedOptions;
use InvalidArgumentException;

final class SeedOptionsParser
{
    private const FRESH = '--fresh';
    private const CATEGORIES = '--categories';
    private const ARTICLES = '--articles';
    private const SEED = '--seed';

    /**
     * @param list<string> $arguments
     * @return SeedOptions
     */
    public function parse(array $arguments): SeedOptions
    {
        $isFresh = false;
        $numbers = [];
        foreach ($arguments as $argument) {
            if ($argument === self::FRESH) {
                if ($isFresh) {
                    throw new InvalidArgumentException('duplicate option ' . self::FRESH);
                }

                $isFresh = true;
                continue;
            }

            $parts = explode('=', $argument, 2);
            $name = $parts[0];
            $isKnown = in_array($name, [self::CATEGORIES, self::ARTICLES, self::SEED], true);
            if (!$isKnown || count($parts) !== 2) {
                throw new InvalidArgumentException("unknown argument $argument");
            }

            if (isset($numbers[$name])) {
                throw new InvalidArgumentException("duplicate option $name");
            }

            $numbers[$name] = $this->parseInteger($name, $parts[1]);
        }

        return new SeedOptions(
            categoryCount: $this->requireRange(
                self::CATEGORIES,
                $numbers[self::CATEGORIES] ?? SeedOptions::DEFAULT_CATEGORIES,
                SeedOptions::MIN_CATEGORIES,
                SeedOptions::MAX_CATEGORIES,
            ),
            articleCount: $this->requireRange(
                self::ARTICLES,
                $numbers[self::ARTICLES] ?? SeedOptions::DEFAULT_ARTICLES,
                SeedOptions::MIN_ARTICLES,
                SeedOptions::MAX_ARTICLES,
            ),
            seed: $this->requireRange(self::SEED, $numbers[self::SEED] ?? SeedOptions::DEFAULT_SEED, 0, SeedOptions::MAX_SEED),
            isFresh: $isFresh,
        );
    }

    private function parseInteger(string $name, string $value): int
    {
        if (!ctype_digit($value)) {
            throw new InvalidArgumentException("$name must be a whole number, got \"$value\"");
        }

        return (int)$value;
    }

    private function requireRange(string $name, int $value, int $min, int $max): int
    {
        if ($value < $min || $value > $max) {
            throw new InvalidArgumentException("$name must be between $min and $max, got $value");
        }

        return $value;
    }
}
