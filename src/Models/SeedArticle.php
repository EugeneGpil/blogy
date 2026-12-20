<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class SeedArticle
{
    /**
     * @param list<int> $categoryPositions
     * @param list<SeedImage> $images
     */
    public function __construct(
        public int $number,
        public string $slug,
        public string $title,
        public string $announce,
        public string $content,
        public int $views,
        public DateTimeImmutable $publishedAt,
        public array $categoryPositions,
        public int $gradientStart,
        public int $gradientEnd,
        public array $images,
    ) {
    }
}
