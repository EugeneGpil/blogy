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
     * @return array<string, array{string, string}>
     */
    public static function articleSlugs(): array
    {
        return [
            'plain' => ['golden-river', '/article/golden-river'],
            'encoded' => ['a&b', '/article/a%26b'],
            'reserved characters are percent-encoded' => ['a b/c', '/article/a%20b%2Fc'],
        ];
    }

    #[Test]
    #[DataProvider('articleSlugs')]
    public function it_builds_an_article_url_with_the_slug_in_the_path(string $slug, string $expected): void
    {
        $this->assertSame($expected, (new UrlGenerator())->buildArticleUrl($slug));
    }

    #[Test]
    public function it_rejects_an_empty_article_slug(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new UrlGenerator())->buildArticleUrl('');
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
