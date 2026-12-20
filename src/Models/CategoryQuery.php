<?php

declare(strict_types=1);

namespace App\Models;

use App\Enum\ArticleSort;
use App\Enum\SortDirection;

final readonly class CategoryQuery
{
    public function __construct(
        public string $slug,
        public ArticleSort $sort,
        public SortDirection $direction,
        public int $page,
    ) {
    }
}
