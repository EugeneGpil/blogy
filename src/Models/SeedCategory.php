<?php

declare(strict_types=1);

namespace App\Models;

final readonly class SeedCategory
{
    public function __construct(
        public string $name,
        public string $slug,
        public string $description,
    ) {
    }
}
