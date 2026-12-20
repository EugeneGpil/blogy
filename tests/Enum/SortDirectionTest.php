<?php

declare(strict_types=1);

namespace Tests\Enum;

use App\Enum\SortDirection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SortDirectionTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: SortDirection}>
     */
    public static function queryValues(): array
    {
        return [
            'asc' => ['asc', SortDirection::Asc],
            'desc' => ['desc', SortDirection::Desc],
            'null' => [null, SortDirection::Desc],
            'empty' => ['', SortDirection::Desc],
            'upper case' => ['ASC', SortDirection::Desc],
            'unknown word' => ['up', SortDirection::Desc],
            'trailing space' => ['asc ', SortDirection::Desc],
            'leading space' => [' asc', SortDirection::Desc],
            'sql fragment' => ['asc; DROP TABLE articles', SortDirection::Desc],
        ];
    }

    #[Test]
    #[DataProvider('queryValues')]
    public function it_reads_ascending_only_for_exactly_asc(?string $raw, SortDirection $expected): void
    {
        $this->assertSame($expected, SortDirection::fromQuery($raw));
    }

    #[Test]
    public function it_gives_the_sql_keyword(): void
    {
        $this->assertSame('DESC', SortDirection::Desc->sql());
        $this->assertSame('ASC', SortDirection::Asc->sql());
    }

    #[Test]
    public function it_flips_to_the_opposite_direction(): void
    {
        $this->assertSame(SortDirection::Asc, SortDirection::Desc->flip());
        $this->assertSame(SortDirection::Desc, SortDirection::Asc->flip());
    }

    #[Test]
    public function it_tells_whether_it_is_ascending(): void
    {
        $this->assertTrue(SortDirection::Asc->isAsc());
        $this->assertFalse(SortDirection::Desc->isAsc());
    }
}
