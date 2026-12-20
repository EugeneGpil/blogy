<?php

declare(strict_types=1);

namespace App\Pagination;

use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use App\Models\SortLink;

final class CategoryUrlBuilder
{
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
        $encodedSlug = rawurlencode($categorySlug);

        return "/category/$encodedSlug?sort={$sort->value}&order={$direction->value}";
    }
}
