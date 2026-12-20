<?php

declare(strict_types=1);

namespace App\Models;

final readonly class CategoryLatestArticles
{
    /**
     * @param Category $category
     * @param list<ArticleCard> $articles
     */
    public function __construct(
        public Category $category,
        public array $articles,
    ) {
    }
}
