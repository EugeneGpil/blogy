<?php

declare(strict_types=1);

namespace App\Models;

final readonly class SeedPlan
{
    /**
     * @param list<SeedCategory> $categories
     * @param list<SeedArticle> $articles
     */
    public function __construct(
        public array $categories,
        public array $articles,
    ) {
    }
}
