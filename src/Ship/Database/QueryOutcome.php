<?php

declare(strict_types=1);

namespace App\Ship\Database;

/**
 * @template-covariant T of array<mixed>|int|float|string|null
 */
final readonly class QueryOutcome
{
    /**
     * @param T $result
     * @param int $rowCount
     */
    private function __construct(
        public array|int|float|string|null $result,
        public int $rowCount,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return self<list<array<string, mixed>>>
     */
    public static function fromRows(array $rows): self
    {
        return new self($rows, count($rows));
    }

    /**
     * @param array<string, mixed> $row
     * @return self<array<string, mixed>>
     */
    public static function fromSingleRow(array $row): self
    {
        return new self($row, 1);
    }

    /**
     * @return self<null>
     */
    public static function fromNoRow(): self
    {
        return new self(null, 0);
    }

    /**
     * @return self<int|float|string|null>
     */
    public static function fromSingleValue(int|float|string|null $value): self
    {
        return new self($value, 1);
    }

    /**
     * @return self<int>
     */
    public static function fromAffectedCount(int $count): self
    {
        return new self($count, $count);
    }
}
