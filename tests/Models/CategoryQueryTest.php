<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use App\Models\CategoryQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CategoryQueryTest extends TestCase
{
    /**
     * @return array<string, array{0: ArticleSort, 1: SortDirection, 2: bool}>
     */
    public static function orders(): array
    {
        return [
            'date desc' => [ArticleSort::Date, SortDirection::Desc, true],
            'date asc' => [ArticleSort::Date, SortDirection::Asc, false],
            'views desc' => [ArticleSort::Views, SortDirection::Desc, false],
            'views asc' => [ArticleSort::Views, SortDirection::Asc, false],
        ];
    }

    #[Test]
    #[DataProvider('orders')]
    public function it_is_the_default_order_only_for_date_descending(ArticleSort $sort, SortDirection $direction, bool $expected): void
    {
        $query = new CategoryQuery('x', $sort, $direction, 1);

        $this->assertSame($expected, $query->isDefaultOrder());
    }
}
