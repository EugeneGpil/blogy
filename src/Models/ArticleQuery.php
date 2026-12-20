<?php

declare(strict_types=1);

namespace App\Models;

final readonly class ArticleQuery
{
    public function __construct(
        public string $slug,
        public bool $countsView,
    ) {
    }
}
