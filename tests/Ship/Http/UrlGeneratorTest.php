<?php

declare(strict_types=1);

namespace Tests\Ship\Http;

use App\Ship\Http\UrlGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UrlGeneratorTest extends TestCase
{
    #[Test]
    public function it_builds_the_home_url(): void
    {
        $this->assertSame('/', (new UrlGenerator())->buildHomeUrl());
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function articleIds(): array
    {
        return [
            'five' => [5, '/article?id=5'],
            'one' => [1, '/article?id=1'],
            'largest int' => [PHP_INT_MAX, '/article?id=' . PHP_INT_MAX],
        ];
    }

    #[Test]
    #[DataProvider('articleIds')]
    public function it_builds_an_article_url_with_the_id_in_the_query(int $id, string $expected): void
    {
        $this->assertSame($expected, (new UrlGenerator())->buildArticleUrl($id));
    }

    #[Test]
    #[DataProvider('invalidArticleIds')]
    public function it_rejects_an_article_id_below_one(int $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new UrlGenerator())->buildArticleUrl($id);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function invalidArticleIds(): array
    {
        return ['zero' => [0], 'negative' => [-3]];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function slugs(): array
    {
        return [
            'plain' => ['travel', '/category/travel'],
            'hyphen' => ['web-dev', '/category/web-dev'],
            'reserved characters are percent-encoded' => ['a b/c?d', '/category/a%20b%2Fc%3Fd'],
        ];
    }

    #[Test]
    #[DataProvider('slugs')]
    public function it_builds_a_category_url_with_the_slug_in_the_path(string $slug, string $expected): void
    {
        $this->assertSame($expected, (new UrlGenerator())->buildCategoryUrl($slug));
    }

    #[Test]
    public function it_rejects_an_empty_category_slug(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new UrlGenerator())->buildCategoryUrl('');
    }

    #[Test]
    public function it_leaves_no_raw_html_characters_in_a_category_url(): void
    {
        $url = (new UrlGenerator())->buildCategoryUrl('x"><script>');

        // Matches one double quote, < or >, e.g. 'x"><' -> match, 'x-y' -> no match.
        $this->assertDoesNotMatchRegularExpression('/["<>]/', $url);
    }
}
