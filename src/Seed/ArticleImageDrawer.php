<?php

declare(strict_types=1);

namespace App\Seed;

use App\Enum\ImageVariant;
use App\Models\SeedArticle;
use App\Models\SeedImage;
use GdImage;
use RuntimeException;

final class ArticleImageDrawer
{
    private const QUALITY = 80;
    private const LABEL_FONT = 5;
    private const LABEL_HEIGHT_DIVISOR = 5;

    public function draw(SeedArticle $article, SeedImage $image): string
    {
        $canvas = $this->createCanvas($image->width, $image->height);
        $this->paintGradient($canvas, $article->gradientStart, $article->gradientEnd, $image->width, $image->height);
        $this->paintLabel($canvas, '#' . $article->number, $image->width, $image->height);

        return $this->encode($canvas, $image->variant);
    }

    private function paintGradient(GdImage $canvas, int $startColor, int $endColor, int $width, int $height): void
    {
        for ($row = 0; $row < $height; $row++) {
            $share = $row / ($height - 1);
            $color = $this->allocateColor($canvas, $this->mixColors($startColor, $endColor, $share));
            imagefilledrectangle($canvas, 0, $row, $width - 1, $row, $color);
        }
    }

    private function mixColors(int $startColor, int $endColor, float $share): int
    {
        $mixed = 0;
        foreach ([16, 8, 0] as $shift) {
            $startChannel = ($startColor >> $shift) & 0xFF;
            $endChannel = ($endColor >> $shift) & 0xFF;
            $mixed |= (int)round($startChannel + ($endChannel - $startChannel) * $share) << $shift;
        }

        return $mixed;
    }

    private function paintLabel(GdImage $canvas, string $label, int $width, int $height): void
    {
        $glyphWidth = imagefontwidth(self::LABEL_FONT);
        $glyphHeight = imagefontheight(self::LABEL_FONT);
        $labelWidth = $glyphWidth * strlen($label);
        $scale = max(1, intdiv($height, self::LABEL_HEIGHT_DIVISOR * $glyphHeight));

        $labelCanvas = $this->createCanvas($labelWidth, $glyphHeight);
        imagealphablending($labelCanvas, false);
        imagesavealpha($labelCanvas, true);
        imagefill($labelCanvas, 0, 0, $this->allocateAlpha($labelCanvas));
        imagestring($labelCanvas, self::LABEL_FONT, 0, 0, $label, $this->allocateColor($labelCanvas, 0xFFFFFF));

        $scaledWidth = $labelWidth * $scale;
        $scaledHeight = $glyphHeight * $scale;
        imagecopyresampled(
            $canvas,
            $labelCanvas,
            intdiv($width - $scaledWidth, 2),
            intdiv($height - $scaledHeight, 2),
            0,
            0,
            $scaledWidth,
            $scaledHeight,
            $labelWidth,
            $glyphHeight,
        );
    }

    private function encode(GdImage $canvas, ImageVariant $variant): string
    {
        ob_start();
        $isEncoded = $variant->getFormat()->encode($canvas, self::QUALITY);
        $bytes = (string)ob_get_clean();
        if (!$isEncoded || $bytes === '') {
            throw new RuntimeException("cannot encode the image variant {$variant->value}");
        }

        return $bytes;
    }

    private function createCanvas(int $width, int $height): GdImage
    {
        $canvas = $width < 1 || $height < 1 ? false : imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            throw new RuntimeException('cannot create an image canvas');
        }

        return $canvas;
    }

    private function allocateColor(GdImage $canvas, int $rgb): int
    {
        $color = imagecolorallocate($canvas, ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
        if ($color === false) {
            throw new RuntimeException('cannot allocate an image color');
        }

        return $color;
    }

    private function allocateAlpha(GdImage $canvas): int
    {
        $color = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($color === false) {
            throw new RuntimeException('cannot allocate an image color');
        }

        return $color;
    }
}
