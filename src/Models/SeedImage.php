<?php

declare(strict_types=1);

namespace App\Models;

use App\Enum\ImageVariant;

final readonly class SeedImage
{
    public function __construct(
        public ImageVariant $variant,
        public string $path,
        public int $width,
        public int $height,
    ) {
    }
}
