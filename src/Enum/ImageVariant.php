<?php

declare(strict_types=1);

namespace App\Enum;

enum ImageVariant: string
{
    case DesktopFallback = 'desktop.fallback';
    case DesktopModern = 'desktop.modern';
    case MobileFallback = 'mobile.fallback';
    case MobileModern = 'mobile.modern';

    public function getWidth(): int
    {
        return match ($this) {
            self::DesktopFallback, self::DesktopModern => 1200,
            self::MobileFallback, self::MobileModern => 600,
        };
    }

    public function getHeight(): int
    {
        return match ($this) {
            self::DesktopFallback, self::DesktopModern => 750,
            self::MobileFallback, self::MobileModern => 375,
        };
    }

    public function getFormat(): ImageFormat
    {
        return match ($this) {
            self::DesktopFallback, self::MobileFallback => ImageFormat::Jpeg,
            self::DesktopModern, self::MobileModern => ImageFormat::Webp,
        };
    }

    public function getExtension(): string
    {
        return $this->getFormat()->value;
    }
}
