<?php

declare(strict_types=1);

namespace App\Models;

use App\Enum\SortDirection;
use App\Ship\View\Page;
use App\Ship\View\SeoMeta;

final readonly class CategoryPage implements Page
{
    /**
     * @param list<SortLink> $sortLinks
     * @param list<ArticleCard> $articles
     */
    public function __construct(
        public Category $category,
        public SortDirection $direction,
        public array $sortLinks,
        public array $articles,
        public Pagination $pagination,
        public string $pageUrlPrefix,
        public SeoMeta $seo,
    ) {
    }
}
