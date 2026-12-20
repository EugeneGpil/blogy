<?php

declare(strict_types=1);

namespace App\Models;

final readonly class SeedOptions
{
    public const DEFAULT_CATEGORIES = 5;
    public const DEFAULT_ARTICLES = 60;
    public const DEFAULT_SEED = 42;
    public const MIN_CATEGORIES = 2;
    public const MAX_CATEGORIES = 50;
    public const MIN_ARTICLES = 1;
    public const MAX_ARTICLES = 5000;
    public const MAX_SEED = 4294967295;

    public function __construct(
        public int $categoryCount,
        public int $articleCount,
        public int $seed,
        public bool $isFresh,
    ) {
    }
}
