<?php

declare(strict_types=1);

namespace App\Models;

final readonly class ArticleImages
{
    public function __construct(
        public ?ImageFile $desktopModern,
        public ?ImageFile $desktopFallback,
        public ?ImageFile $mobileModern,
        public ?ImageFile $mobileFallback,
    ) {
    }

    public function pickShareImage(): ?ImageFile
    {
        return $this->desktopFallback ?? $this->mobileFallback;
    }

    public function pickCover(): ImageFile
    {
        return $this->mobileFallback ?? $this->desktopFallback ?? ImageFile::placeholder();
    }
}
