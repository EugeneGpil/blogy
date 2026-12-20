<?php

declare(strict_types=1);

namespace Tests\Seo;

use App\Models\ArticleDetail;
use App\Models\ArticleImages;
use App\Models\Category;
use App\Models\ImageFile;
use App\Models\Pagination;
use App\Seo\ArticleSchema;
use App\Seo\SeoMetaBuilder;
use App\Ship\Http\SiteUrl;
use App\Ship\Http\UrlGenerator;
use App\Ship\View\SeoRobots;
use App\Ship\View\SeoType;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SeoMetaBuilderTest extends TestCase
{
    private const string BASE = 'http://blogy.lc';

    private string|false $savedAppUrl = false;

    protected function setUp(): void
    {
        $this->savedAppUrl = getenv('APP_URL');
        putenv('APP_URL=' . self::BASE);
    }

    protected function tearDown(): void
    {
        putenv($this->savedAppUrl === false ? 'APP_URL' : "APP_URL=$this->savedAppUrl");
    }

    #[Test]
    public function it_builds_the_home_meta(): void
    {
        $seo = $this->builder()->buildHome();

        $this->assertSame('Blogy - latest articles by category', $seo->title);
        $this->assertNotSame('', $seo->description);
        $this->assertSame(self::BASE . '/', $seo->canonicalUrl);
        $this->assertSame(SeoType::Website, $seo->type);
        $this->assertSame(SeoRobots::Index, $seo->robots);
        $this->assertNull($seo->prevUrl);
        $this->assertNull($seo->nextUrl);
        $this->assertNull($seo->schema);
    }

    #[Test]
    public function it_builds_the_first_category_page_with_a_clean_canonical_and_a_next_link(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(), $this->pagination(page: 1, pages: 3));

        $this->assertSame('Travel - Blogy', $seo->title);
        $this->assertSame(self::BASE . '/category/travel', $seo->canonicalUrl);
        $this->assertSame(SeoRobots::Index, $seo->robots);
        $this->assertNull($seo->prevUrl);
        $this->assertSame(self::BASE . '/category/travel?page=2', $seo->nextUrl);
    }

    #[Test]
    public function it_builds_a_middle_category_page_with_both_neighbours(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(), $this->pagination(page: 3, pages: 5));

        $this->assertSame('Travel - page 3 - Blogy', $seo->title);
        $this->assertSame(self::BASE . '/category/travel?page=3', $seo->canonicalUrl);
        $this->assertSame(self::BASE . '/category/travel?page=2', $seo->prevUrl);
        $this->assertSame(self::BASE . '/category/travel?page=4', $seo->nextUrl);
        $this->assertSame(SeoRobots::Index, $seo->robots);
    }

    #[Test]
    public function it_links_page_two_back_to_the_clean_category_url(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(), $this->pagination(page: 2, pages: 3));

        $this->assertSame(self::BASE . '/category/travel', $seo->prevUrl);
        $this->assertSame(self::BASE . '/category/travel?page=2', $seo->canonicalUrl);
    }

    #[Test]
    public function it_has_no_next_link_on_the_last_category_page(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(), $this->pagination(page: 3, pages: 3));

        $this->assertNull($seo->nextUrl);
        $this->assertSame(self::BASE . '/category/travel?page=2', $seo->prevUrl);
    }

    #[Test]
    public function it_has_no_neighbours_for_a_single_category_page(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(), $this->pagination(page: 1, pages: 1));

        $this->assertNull($seo->prevUrl);
        $this->assertNull($seo->nextUrl);
        $this->assertSame('Travel - Blogy', $seo->title);
    }

    #[Test]
    public function it_uses_the_category_description(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(description: 'Trips and tips.'), $this->pagination());

        $this->assertSame('Trips and tips.', $seo->description);
    }

    #[Test]
    public function it_falls_back_to_a_generated_description_for_an_empty_one(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(description: ''), $this->pagination());

        $this->assertSame('Articles about Travel.', $seo->description);
    }

    #[Test]
    public function it_keeps_a_description_of_exactly_160_characters(): void
    {
        $text = str_repeat('a', 160);

        $seo = $this->builder()->buildDefaultOrderCategory($this->category(description: $text), $this->pagination());

        $this->assertSame($text, $seo->description);
    }

    #[Test]
    public function it_cuts_a_longer_description_to_160_characters_ending_with_dots(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(description: str_repeat('a', 161)), $this->pagination());

        $this->assertSame(160, mb_strlen($seo->description));
        $this->assertStringEndsWith('...', $seo->description);
    }

    #[Test]
    public function it_cuts_a_long_multibyte_description_by_characters(): void
    {
        $seo = $this->builder()->buildDefaultOrderCategory($this->category(description: str_repeat("\u{00e9}", 300)), $this->pagination());

        $this->assertSame(160, mb_strlen($seo->description));
        $this->assertStringEndsWith('...', $seo->description);
        $this->assertTrue(mb_check_encoding($seo->description, 'UTF-8'));
    }

    #[Test]
    public function it_marks_a_sorted_category_as_noindex_with_the_default_order_canonical(): void
    {
        $seo = $this->builder()->buildSortedCategory($this->category(), $this->pagination(page: 1, pages: 3));

        $this->assertSame(SeoRobots::NoIndex, $seo->robots);
        $this->assertSame(self::BASE . '/category/travel', $seo->canonicalUrl);
        $this->assertNull($seo->prevUrl);
        $this->assertNull($seo->nextUrl);
    }

    #[Test]
    public function it_points_a_sorted_later_page_at_the_default_order_of_the_same_page(): void
    {
        $seo = $this->builder()->buildSortedCategory($this->category(), $this->pagination(page: 2, pages: 3));

        $this->assertSame(SeoRobots::NoIndex, $seo->robots);
        $this->assertSame(self::BASE . '/category/travel?page=2', $seo->canonicalUrl);
        $this->assertNull($seo->prevUrl);
        $this->assertNull($seo->nextUrl);
    }

    #[Test]
    public function it_builds_the_article_meta(): void
    {
        $article = $this->article(announce: 'A short announce.');

        $seo = $this->builder()->buildArticle($article);

        $this->assertSame(SeoType::Article, $seo->type);
        $this->assertSame(SeoRobots::Index, $seo->robots);
        $this->assertSame(self::BASE . '/article/golden-river', $seo->canonicalUrl);
        $this->assertSame('Golden River - Blogy', $seo->title);
        $this->assertSame('A short announce.', $seo->description);
        $this->assertNull($seo->prevUrl);
        $this->assertNull($seo->nextUrl);
    }

    #[Test]
    public function it_cuts_a_long_announce_to_160_characters(): void
    {
        $seo = $this->builder()->buildArticle($this->article(announce: str_repeat('b', 400)));

        $this->assertSame(160, mb_strlen($seo->description));
        $this->assertStringEndsWith('...', $seo->description);
    }

    #[Test]
    public function it_shares_the_desktop_fallback_image_with_its_size(): void
    {
        $images = new ArticleImages(
            desktopModern: new ImageFile('/uploads/articles/d.webp', 1200, 750),
            desktopFallback: new ImageFile('/uploads/articles/d.jpg', 1200, 750),
            mobileModern: null,
            mobileFallback: new ImageFile('/uploads/articles/m.jpg', 600, 400),
        );

        $seo = $this->builder()->buildArticle($this->article(images: $images));

        $this->assertSame(self::BASE . '/uploads/articles/d.jpg', $seo->imageUrl);
        $this->assertSame(1200, $seo->imageWidth);
        $this->assertSame(750, $seo->imageHeight);
    }

    #[Test]
    public function it_shares_the_mobile_fallback_when_there_is_no_desktop_one(): void
    {
        $images = new ArticleImages(null, null, null, new ImageFile('/uploads/articles/m.jpg', 600, 400));

        $seo = $this->builder()->buildArticle($this->article(images: $images));

        $this->assertSame(self::BASE . '/uploads/articles/m.jpg', $seo->imageUrl);
        $this->assertSame(600, $seo->imageWidth);
        $this->assertSame(400, $seo->imageHeight);
    }

    #[Test]
    public function it_shares_no_image_and_never_the_placeholder_for_an_article_without_one(): void
    {
        $seo = $this->builder()->buildArticle($this->article());

        $this->assertNull($seo->imageUrl);
        $this->assertNull($seo->imageWidth);
        $this->assertNull($seo->imageHeight);
    }

    #[Test]
    public function it_attaches_an_article_schema_describing_the_article(): void
    {
        $images = new ArticleImages(null, new ImageFile('/uploads/articles/d.jpg', 1200, 750), null, null);
        $article = $this->article(announce: 'Announce', publishedAt: new DateTimeImmutable('2024-05-06 07:08:09+00:00'), images: $images);

        $seo = $this->builder()->buildArticle($article);

        $this->assertInstanceOf(ArticleSchema::class, $seo->schema);
        $data = $seo->schema->getJsonLdData();
        $this->assertSame('Golden River', $data['headline']);
        $this->assertSame('Announce', $data['description']);
        $this->assertSame(self::BASE . '/article/golden-river', $data['mainEntityOfPage']);
        $this->assertSame('2024-05-06T07:08:09+00:00', $data['datePublished']);
        $this->assertSame(self::BASE . '/uploads/articles/d.jpg', $data['image']);
    }

    #[Test]
    public function it_trims_the_trailing_slash_of_app_url_in_every_url(): void
    {
        putenv('APP_URL=' . self::BASE . '/');

        $this->assertSame(self::BASE . '/', $this->builder()->buildHome()->canonicalUrl);
        $this->assertSame(
            self::BASE . '/category/travel',
            $this->builder()->buildDefaultOrderCategory($this->category(), $this->pagination())->canonicalUrl,
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function builders(): array
    {
        return ['home' => ['home'], 'category' => ['category'], 'sorted' => ['sorted'], 'article' => ['article']];
    }

    #[Test]
    #[DataProvider('builders')]
    public function it_fails_when_app_url_is_not_set(string $kind): void
    {
        putenv('APP_URL');
        $this->expectException(\RuntimeException::class);
        $builder = $this->builder();

        match ($kind) {
            'home' => $builder->buildHome(),
            'category' => $builder->buildDefaultOrderCategory($this->category(), $this->pagination()),
            'sorted' => $builder->buildSortedCategory($this->category(), $this->pagination()),
            default => $builder->buildArticle($this->article()),
        };
    }

    private function builder(): SeoMetaBuilder
    {
        return new SeoMetaBuilder(new SiteUrl(), new UrlGenerator());
    }

    private function category(string $description = 'About travel'): Category
    {
        return new Category(1, 'Travel', 'travel', $description);
    }

    private function pagination(int $page = 1, int $pages = 1): Pagination
    {
        return new Pagination($page, $pages, 9, ($page - 1) * 9, range(1, $pages));
    }

    private function article(
        string $announce = 'Announce',
        ?DateTimeImmutable $publishedAt = null,
        ?ArticleImages $images = null,
    ): ArticleDetail {
        return new ArticleDetail(
            id: 7,
            slug: 'golden-river',
            title: 'Golden River',
            announce: $announce,
            content: "One\n\nTwo",
            views: 0,
            publishedAt: $publishedAt,
            images: $images ?? new ArticleImages(null, null, null, null),
        );
    }
}
