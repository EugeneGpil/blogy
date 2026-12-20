<?php

declare(strict_types=1);

namespace Tests\Seo;

use App\Seo\SitemapFileName;
use App\Seo\SitemapUrlBuilder;
use App\Ship\Http\SiteUrl;
use App\Ship\Http\UrlGenerator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SitemapUrlBuilderTest extends TestCase
{
    private string|false $savedAppUrl = false;

    protected function setUp(): void
    {
        $this->savedAppUrl = getenv('APP_URL');
        putenv('APP_URL=http://blogy.lc');
    }

    protected function tearDown(): void
    {
        putenv($this->savedAppUrl === false ? 'APP_URL' : "APP_URL=$this->savedAppUrl");
    }

    #[Test]
    public function it_builds_the_absolute_index_url(): void
    {
        $this->assertSame('http://blogy.lc/sitemap.xml', $this->builder()->buildIndexUrl());
    }

    #[Test]
    public function it_builds_the_absolute_url_of_a_child_file(): void
    {
        $this->assertSame('http://blogy.lc/sitemap-articles-1.xml', $this->builder()->buildFileUrl('sitemap-articles-1.xml'));
    }

    #[Test]
    public function it_trims_the_trailing_slash_of_app_url(): void
    {
        putenv('APP_URL=http://blogy.lc/');

        $this->assertSame('http://blogy.lc/sitemap.xml', $this->builder()->buildIndexUrl());
        $this->assertSame('http://blogy.lc/sitemap-articles-1.xml', $this->builder()->buildFileUrl('sitemap-articles-1.xml'));
    }

    #[Test]
    public function it_builds_absolute_page_urls(): void
    {
        $builder = $this->builder();

        $this->assertSame('http://blogy.lc/', $builder->buildHomeUrl());
        $this->assertSame('http://blogy.lc/category/web-dev', $builder->buildCategoryUrl('web-dev'));
        $this->assertSame('http://blogy.lc/article/golden-river', $builder->buildArticleUrl('golden-river'));
    }

    #[Test]
    public function it_fails_when_app_url_is_not_set(): void
    {
        putenv('APP_URL');

        $this->expectException(RuntimeException::class);

        $this->builder()->buildIndexUrl();
    }

    private function builder(): SitemapUrlBuilder
    {
        return new SitemapUrlBuilder(new SiteUrl(), new UrlGenerator(), new SitemapFileName());
    }
}
