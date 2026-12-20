<?php

declare(strict_types=1);

namespace Tests\Ship\View;

use App\Ship\View\SeoMeta;
use App\Ship\View\SeoRobots;
use App\Ship\View\SeoType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SeoMetaTest extends TestCase
{
    #[Test]
    public function it_has_the_robots_values_search_engines_read(): void
    {
        $this->assertSame('index,follow', SeoRobots::Index->value);
        $this->assertSame('noindex,follow', SeoRobots::NoIndex->value);
    }

    #[Test]
    public function it_has_the_open_graph_type_values(): void
    {
        $this->assertSame('website', SeoType::Website->value);
        $this->assertSame('article', SeoType::Article->value);
    }

    #[Test]
    public function it_builds_an_indexable_website_page_by_default(): void
    {
        $seo = SeoMeta::indexable(title: 'T', description: 'D', canonicalUrl: 'http://blogy.lc/');

        $this->assertSame('T', $seo->title);
        $this->assertSame('D', $seo->description);
        $this->assertSame('http://blogy.lc/', $seo->canonicalUrl);
        $this->assertSame(SeoRobots::Index, $seo->robots);
        $this->assertSame(SeoType::Website, $seo->type);
        $this->assertNull($seo->imageUrl);
        $this->assertNull($seo->imageWidth);
        $this->assertNull($seo->imageHeight);
        $this->assertNull($seo->prevUrl);
        $this->assertNull($seo->nextUrl);
        $this->assertNull($seo->schema);
    }

    #[Test]
    public function it_keeps_every_optional_field_given_to_an_indexable_page(): void
    {
        $seo = SeoMeta::indexable(
            title: 'T',
            description: 'D',
            canonicalUrl: 'http://blogy.lc/article/a',
            type: SeoType::Article,
            imageUrl: 'http://blogy.lc/uploads/a.jpg',
            imageWidth: 800,
            imageHeight: 500,
            prevUrl: 'http://blogy.lc/p',
            nextUrl: 'http://blogy.lc/n',
        );

        $this->assertSame(SeoType::Article, $seo->type);
        $this->assertSame('http://blogy.lc/uploads/a.jpg', $seo->imageUrl);
        $this->assertSame(800, $seo->imageWidth);
        $this->assertSame(500, $seo->imageHeight);
        $this->assertSame('http://blogy.lc/p', $seo->prevUrl);
        $this->assertSame('http://blogy.lc/n', $seo->nextUrl);
    }

    #[Test]
    public function it_builds_a_sorted_variant_that_is_not_indexed_but_has_a_canonical(): void
    {
        $seo = SeoMeta::sortedVariant('T', 'D', 'http://blogy.lc/category/x');

        $this->assertSame(SeoRobots::NoIndex, $seo->robots);
        $this->assertSame('http://blogy.lc/category/x', $seo->canonicalUrl);
        $this->assertSame('T', $seo->title);
        $this->assertSame('D', $seo->description);
        $this->assertNull($seo->prevUrl);
        $this->assertNull($seo->nextUrl);
    }

    #[Test]
    public function it_builds_an_error_page_meta_that_is_not_indexed_and_has_no_canonical(): void
    {
        $seo = SeoMeta::forErrorPage('Page not found - Blogy');

        $this->assertSame('Page not found - Blogy', $seo->title);
        $this->assertSame('', $seo->description);
        $this->assertNull($seo->canonicalUrl);
        $this->assertSame(SeoRobots::NoIndex, $seo->robots);
    }
}
