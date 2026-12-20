<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class ArticleDetail
{
    public function __construct(
        public int $id,
        public string $title,
        public string $announce,
        public string $content,
        public int $views,
        public ?DateTimeImmutable $publishedAt,
        public ArticleImages $images,
    ) {
    }
}
