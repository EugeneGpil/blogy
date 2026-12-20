<?php

declare(strict_types=1);

namespace Tests\Enum;

use App\Enum\ImageFormat;
use App\Enum\ImageVariant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ImageVariantTest extends TestCase
{
    /**
     * @return array<string, array{0: ImageVariant, 1: string, 2: int, 3: int, 4: string, 5: ImageFormat}>
     */
    public static function variants(): array
    {
        return [
            'desktop fallback' => [ImageVariant::DesktopFallback, 'desktop.fallback', 1200, 750, 'jpg', ImageFormat::Jpeg],
            'desktop modern' => [ImageVariant::DesktopModern, 'desktop.modern', 1200, 750, 'webp', ImageFormat::Webp],
            'mobile fallback' => [ImageVariant::MobileFallback, 'mobile.fallback', 600, 375, 'jpg', ImageFormat::Jpeg],
            'mobile modern' => [ImageVariant::MobileModern, 'mobile.modern', 600, 375, 'webp', ImageFormat::Webp],
        ];
    }

    #[Test]
    #[DataProvider('variants')]
    public function it_describes_each_variant(
        ImageVariant $variant,
        string $value,
        int $width,
        int $height,
        string $extension,
        ImageFormat $format,
    ): void {
        $this->assertSame($value, $variant->value);
        $this->assertSame($width, $variant->getWidth());
        $this->assertSame($height, $variant->getHeight());
        $this->assertSame($extension, $variant->getExtension());
        $this->assertSame($format, $variant->getFormat());
    }

    #[Test]
    public function it_has_exactly_four_variants(): void
    {
        $this->assertCount(4, ImageVariant::cases());
    }

    #[Test]
    public function it_backs_the_formats_with_their_extensions(): void
    {
        $this->assertSame('jpg', ImageFormat::Jpeg->value);
        $this->assertSame('webp', ImageFormat::Webp->value);
    }

    #[Test]
    public function it_encodes_a_jpeg_to_the_output(): void
    {
        $bytes = $this->capture(ImageFormat::Jpeg);

        $this->assertStringStartsWith("\xFF\xD8\xFF", $bytes);
    }

    #[Test]
    public function it_encodes_a_webp_to_the_output(): void
    {
        $bytes = $this->capture(ImageFormat::Webp);

        $this->assertSame('RIFF', substr($bytes, 0, 4));
        $this->assertSame('WEBP', substr($bytes, 8, 4));
    }

    private function capture(ImageFormat $format): string
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        $isEncoded = $format->encode($image, 80);
        $bytes = (string)ob_get_clean();

        $this->assertTrue($isEncoded);

        return $bytes;
    }
}
