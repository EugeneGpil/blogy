<?php

declare(strict_types=1);

namespace App\Models;

final readonly class SeedResult
{
    public function __construct(
        public int $categoryCount,
        public int $articleCount,
        public int $imageCount,
        public float $seconds,
    ) {
    }
}
