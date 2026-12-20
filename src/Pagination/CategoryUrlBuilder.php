<?php

declare(strict_types=1);

namespace App\Pagination;

use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use App\Models\SortLink;
use App\Ship\Http\UrlGenerator;

final class CategoryUrlBuilder
{
    public function __construct(private readonly UrlGenerator $urls)
    {
    }

    /**
     * @param string $categorySlug
     * @param ArticleSort $sort
     * @param SortDirection $direction
     * @return list<SortLink>
     */
    public function buildSortLinks(string $categorySlug, ArticleSort $sort, SortDirection $direction): array
    {
        $links = [];
        foreach (ArticleSort::cases() as $case) {
            $isCurrent = $case === $sort;
            $linkDirection = $isCurrent ? $direction->flip() : SortDirection::Desc;
            $links[] = new SortLink($case->label(), $this->buildBaseUrl($categorySlug, $case, $linkDirection), $isCurrent);
        }

        return $links;
    }

    public function buildPageUrlPrefix(string $categorySlug, ArticleSort $sort, SortDirection $direction): string
    {
        return $this->buildBaseUrl($categorySlug, $sort, $direction) . '&page=';
    }

    private function buildBaseUrl(string $categorySlug, ArticleSort $sort, SortDirection $direction): string
    {
        return $this->urls->buildCategoryUrl($categorySlug) . "?sort={$sort->value}&order={$direction->value}";
    }
}
