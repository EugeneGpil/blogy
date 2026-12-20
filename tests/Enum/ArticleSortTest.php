<?php

declare(strict_types=1);

namespace Tests\Enum;

use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArticleSortTest extends TestCase
{
    /**
     * @return array<string, array{0: ArticleSort, 1: SortDirection, 2: string}>
     */
    public static function orderings(): array
    {
        return [
            'date desc' => [ArticleSort::Date, SortDirection::Desc, 'ac.published_at DESC, ac.article_id DESC'],
            'date asc' => [ArticleSort::Date, SortDirection::Asc, 'ac.published_at ASC, ac.article_id ASC'],
            'views desc' => [ArticleSort::Views, SortDirection::Desc, 'ac.views DESC, ac.article_id DESC'],
            'views asc' => [ArticleSort::Views, SortDirection::Asc, 'ac.views ASC, ac.article_id ASC'],
        ];
    }

    #[Test]
    #[DataProvider('orderings')]
    public function it_orders_with_the_article_id_as_tie_breaker_in_the_same_direction(
        ArticleSort $sort,
        SortDirection $direction,
        string $expected,
    ): void {
        $this->assertSame($expected, $sort->orderBy($direction));
    }

    #[Test]
    public function it_has_the_documented_values(): void
    {
        $this->assertSame('date', ArticleSort::Date->value);
        $this->assertSame('views', ArticleSort::Views->value);
    }

    #[Test]
    public function it_has_fixed_labels(): void
    {
        $this->assertSame('Latest', ArticleSort::Date->label());
        $this->assertSame('Most viewed', ArticleSort::Views->label());
    }

    #[Test]
    public function it_resolves_the_whitelisted_values(): void
    {
        $this->assertSame(ArticleSort::Date, ArticleSort::tryFrom('date'));
        $this->assertSame(ArticleSort::Views, ArticleSort::tryFrom('views'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unknownValues(): array
    {
        return [
            'unknown word' => ['x'],
            'empty string' => [''],
            'upper case' => ['DATE'],
            'sql fragment' => ['views; DROP TABLE articles'],
        ];
    }

    #[Test]
    #[DataProvider('unknownValues')]
    public function it_resolves_nothing_outside_the_whitelist(string $value): void
    {
        $this->assertNull(ArticleSort::tryFrom($value));
    }

    /**
     * @return array<string, array{0: ?string, 1: ArticleSort}>
     */
    public static function queryValues(): array
    {
        return [
            'views' => ['views', ArticleSort::Views],
            'date' => ['date', ArticleSort::Date],
            'null' => [null, ArticleSort::Date],
            'empty' => ['', ArticleSort::Date],
            'unknown' => ['foo', ArticleSort::Date],
            'upper case' => ['VIEWS', ArticleSort::Date],
            'trailing space' => ['views ', ArticleSort::Date],
            'sql fragment' => ['views; DROP TABLE articles', ArticleSort::Date],
        ];
    }

    #[Test]
    #[DataProvider('queryValues')]
    public function it_reads_a_sort_from_the_query_with_date_as_the_fallback(?string $raw, ArticleSort $expected): void
    {
        $this->assertSame($expected, ArticleSort::fromQuery($raw));
    }
}
