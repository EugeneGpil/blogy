<?php

declare(strict_types=1);

namespace App\Models;

final readonly class SitemapReport
{
    public function __construct(
        public int $childFileCount,
        public int $urlCount,
        public int $staleFileCount,
    ) {
    }
}
