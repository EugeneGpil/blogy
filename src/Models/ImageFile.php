<?php

declare(strict_types=1);

namespace App\Models;

final readonly class ImageFile
{
    public function __construct(
        public string $path,
        public int $width,
        public int $height,
    ) {
    }
}
