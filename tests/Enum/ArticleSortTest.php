<?php

declare(strict_types=1);

namespace Tests\Enum;

use App\Enum\ArticleSort;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArticleSortTest extends TestCase
{
    #[Test]
    public function it_orders_by_date_with_the_article_id_as_tie_breaker(): void
    {
        $this->assertSame('ac.published_at DESC, ac.article_id DESC', ArticleSort::Date->orderBy());
    }

    #[Test]
    public function it_orders_by_views_with_the_article_id_as_tie_breaker(): void
    {
        $this->assertSame('ac.views DESC, ac.article_id DESC', ArticleSort::Views->orderBy());
    }

    #[Test]
    public function it_has_the_documented_values(): void
    {
        $this->assertSame('date', ArticleSort::Date->value);
        $this->assertSame('views', ArticleSort::Views->value);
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
}
