<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class ArticleCard
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $title,
        public string $announce,
        public DateTimeImmutable $publishedAt,
        public ArticleImages $images,
    ) {
    }
}
