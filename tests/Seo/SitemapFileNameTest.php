<?php

declare(strict_types=1);

namespace Tests\Seo;

use App\Seo\SitemapFileName;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SitemapFileNameTest extends TestCase
{
    #[Test]
    public function it_names_the_index_file(): void
    {
        $this->assertSame('sitemap.xml', (new SitemapFileName())->index());
    }

    #[Test]
    public function it_names_a_category_file_by_its_number(): void
    {
        $this->assertSame('sitemap-categories-2.xml', (new SitemapFileName())->categories(2));
    }

    #[Test]
    public function it_names_an_article_file_by_its_number(): void
    {
        $this->assertSame('sitemap-articles-1.xml', (new SitemapFileName())->articles(1));
    }

    #[Test]
    public function it_names_the_robots_file(): void
    {
        $this->assertSame('robots.txt', (new SitemapFileName())->robots());
    }

    #[Test]
    public function it_gives_a_glob_that_matches_children_but_not_the_index(): void
    {
        $glob = (new SitemapFileName())->getChildGlob();

        $this->assertSame('sitemap-*.xml', $glob);
        $this->assertTrue(fnmatch($glob, 'sitemap-articles-1.xml'));
        $this->assertFalse(fnmatch($glob, 'sitemap.xml'));
    }
}
