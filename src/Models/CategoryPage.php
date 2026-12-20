<?php

declare(strict_types=1);

namespace App\Models;

use App\Enum\SortDirection;
use App\Ship\View\Page;

final readonly class CategoryPage implements Page
{
    /**
     * @param Category $category
     * @param SortDirection $direction
     * @param list<SortLink> $sortLinks
     * @param list<ArticleCard> $articles
     * @param Pagination $pagination
     * @param string $pageUrlPrefix
     */
    public function __construct(
        public Category $category,
        public SortDirection $direction,
        public array $sortLinks,
        public array $articles,
        public Pagination $pagination,
        public string $pageUrlPrefix,
    ) {
    }
}
