<?php

declare(strict_types=1);

namespace App\Models;

use App\Ship\View\Page;
use App\Ship\View\SeoMeta;

final readonly class ArticlePage implements Page
{
    /**
     * @param ArticleDetail $article
     * @param list<Category> $categories
     * @param list<ArticleCard> $similar
     * @param SeoMeta $seo
     */
    public function __construct(
        public ArticleDetail $article,
        public array $categories,
        public array $similar,
        public SeoMeta $seo,
    ) {
    }
}
