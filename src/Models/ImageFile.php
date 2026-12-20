<?php

declare(strict_types=1);

namespace App\Models;

final readonly class ImageFile
{
    public const string PUBLIC_UPLOADS_PREFIX = '/uploads/';
    public const string PLACEHOLDER_PATH = '/images/placeholder.svg';
    public const int PLACEHOLDER_WIDTH = 1200;
    public const int PLACEHOLDER_HEIGHT = 750;

    public function __construct(
        public string $path,
        public int $width,
        public int $height,
    ) {
    }

    public static function placeholder(): self
    {
        return new self(self::PLACEHOLDER_PATH, self::PLACEHOLDER_WIDTH, self::PLACEHOLDER_HEIGHT);
    }

    public static function isPublicUploadPath(string $path): bool
    {
        // Matches /uploads/ plus characters that are none of: whitespace, comma, any Unicode category C character
        // (control, format, unassigned, private use), '%' and '\' (browsers decode them into '..' or '/'), '?', '#':
        // /uploads/a.jpg -> match, /uploads/%2e%2e/x.svg -> no match
        $isShapeValid = preg_match('#^' . self::PUBLIC_UPLOADS_PREFIX . '[^\s,\p{C}%\\\\?\#]+$#Du', $path) === 1;

        return $isShapeValid && !in_array('..', explode('/', $path), true);
    }
}
