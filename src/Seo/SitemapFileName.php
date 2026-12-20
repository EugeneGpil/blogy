<?php

declare(strict_types=1);

namespace App\Seo;

final class SitemapFileName
{
    public function index(): string
    {
        return 'sitemap.xml';
    }

    public function categories(int $page): string
    {
        return "sitemap-categories-$page.xml";
    }

    public function articles(int $page): string
    {
        return "sitemap-articles-$page.xml";
    }

    public function robots(): string
    {
        return 'robots.txt';
    }

    public function getChildGlob(): string
    {
        return 'sitemap-*.xml';
    }
}
