<?php

declare(strict_types=1);

namespace App\Seo;

use App\Ship\Http\SiteUrl;
use App\Ship\Http\UrlGenerator;

final class SitemapUrlBuilder
{
    public function __construct(
        private readonly SiteUrl $siteUrl,
        private readonly UrlGenerator $urls,
        private readonly SitemapFileName $sitemapFileName,
    ) {
    }

    public function buildIndexUrl(): string
    {
        return $this->buildFileUrl($this->sitemapFileName->index());
    }

    public function buildFileUrl(string $fileName): string
    {
        return $this->siteUrl->absolute("/$fileName");
    }

    public function buildHomeUrl(): string
    {
        return $this->siteUrl->absolute($this->urls->buildHomeUrl());
    }

    public function buildCategoryUrl(string $slug): string
    {
        return $this->siteUrl->absolute($this->urls->buildCategoryUrl($slug));
    }

    public function buildArticleUrl(string $slug): string
    {
        return $this->siteUrl->absolute($this->urls->buildArticleUrl($slug));
    }
}
