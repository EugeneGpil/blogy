<?php

declare(strict_types=1);

namespace App\Seo;

use App\Models\ArticleDetail;
use App\Models\Category;
use App\Models\Pagination;
use App\Ship\Http\SiteUrl;
use App\Ship\Http\UrlGenerator;
use App\Ship\View\SeoMeta;
use App\Ship\View\SeoType;

final class SeoMetaBuilder
{
    private const string SITE_NAME = 'Blogy';
    private const string HOME_TITLE = 'Blogy - latest articles by category';
    private const string HOME_DESCRIPTION = 'Blogy is a small blog: the latest articles from every category, with sorting and similar reads.';
    private const int FIRST_PAGE = 1;
    private const int DESCRIPTION_MAX_WIDTH = 160;
    private const string TRIM_MARKER = '...';

    public function __construct(
        private readonly SiteUrl $siteUrl,
        private readonly UrlGenerator $urls,
    ) {
    }

    public function buildHome(): SeoMeta
    {
        return SeoMeta::indexable(
            self::HOME_TITLE,
            self::HOME_DESCRIPTION,
            $this->siteUrl->absolute($this->urls->buildHomeUrl()),
        );
    }

    public function buildDefaultOrderCategory(Category $category, Pagination $pagination): SeoMeta
    {
        return SeoMeta::indexable(
            title: $this->buildCategoryTitle($category, $pagination),
            description: $this->buildCategoryDescription($category),
            canonicalUrl: $this->buildCategoryPageUrl($category->slug, $pagination->page),
            prevUrl: $pagination->hasPrevious() ? $this->buildCategoryPageUrl($category->slug, $pagination->page - 1) : null,
            nextUrl: $pagination->hasNext() ? $this->buildCategoryPageUrl($category->slug, $pagination->page + 1) : null,
        );
    }

    public function buildSortedCategory(Category $category, Pagination $pagination): SeoMeta
    {
        return SeoMeta::sortedVariant(
            $this->buildCategoryTitle($category, $pagination),
            $this->buildCategoryDescription($category),
            $this->buildCategoryPageUrl($category->slug, $pagination->page),
        );
    }

    public function buildArticle(ArticleDetail $article): SeoMeta
    {
        $description = $this->trimDescription($article->announce);
        $url = $this->siteUrl->absolute($this->urls->buildArticleUrl($article->slug));
        $image = $article->images->pickShareImage();
        $imageUrl = $image === null ? null : $this->siteUrl->absolute($image->path);

        return SeoMeta::indexable(
            title: "$article->title - " . self::SITE_NAME,
            description: $description,
            canonicalUrl: $url,
            type: SeoType::Article,
            imageUrl: $imageUrl,
            imageWidth: $image?->width,
            imageHeight: $image?->height,
            schema: new ArticleSchema(
                headline: $article->title,
                description: $description,
                url: $url,
                imageUrl: $imageUrl,
                publishedAt: $article->publishedAt,
            ),
        );
    }

    private function buildCategoryTitle(Category $category, Pagination $pagination): string
    {
        if ($pagination->hasPrevious()) {
            return "$category->name - page $pagination->page - " . self::SITE_NAME;
        }

        return "$category->name - " . self::SITE_NAME;
    }

    private function buildCategoryDescription(Category $category): string
    {
        return $this->trimDescription($category->description === '' ? "Articles about $category->name." : $category->description);
    }

    private function buildCategoryPageUrl(string $slug, int $page): string
    {
        $url = $this->siteUrl->absolute($this->urls->buildCategoryUrl($slug));

        return $page > self::FIRST_PAGE ? "$url?page=$page" : $url;
    }

    private function trimDescription(string $text): string
    {
        return mb_strimwidth($text, 0, self::DESCRIPTION_MAX_WIDTH, self::TRIM_MARKER);
    }
}
