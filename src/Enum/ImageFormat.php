<?php

declare(strict_types=1);

namespace App\Enum;

use GdImage;

enum ImageFormat: string
{
    case Jpeg = 'jpg';
    case Webp = 'webp';

    public function encode(GdImage $canvas, int $quality): bool
    {
        return match ($this) {
            self::Jpeg => imagejpeg($canvas, null, $quality),
            self::Webp => imagewebp($canvas, null, $quality),
        };
    }
}
