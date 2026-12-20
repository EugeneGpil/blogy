<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\ArticleImages;
use App\Models\ImageFile;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArticleImagesTest extends TestCase
{
    #[Test]
    public function it_picks_the_mobile_fallback_first(): void
    {
        $images = $this->images(desktopFallback: new ImageFile('/uploads/d.jpg', 2, 2), mobileFallback: new ImageFile('/uploads/m.jpg', 1, 1));

        $this->assertEquals(new ImageFile('/uploads/m.jpg', 1, 1), $images->pickCover());
    }

    #[Test]
    public function it_picks_the_desktop_fallback_without_a_mobile_one(): void
    {
        $images = $this->images(desktopFallback: new ImageFile('/uploads/d.jpg', 2, 2));

        $this->assertEquals(new ImageFile('/uploads/d.jpg', 2, 2), $images->pickCover());
    }

    #[Test]
    public function it_picks_the_placeholder_without_any_image(): void
    {
        $this->assertEquals(ImageFile::placeholder(), $this->images()->pickCover());
    }

    #[Test]
    public function it_picks_the_placeholder_when_only_modern_variants_exist(): void
    {
        $images = $this->images(
            desktopModern: new ImageFile('/uploads/d.webp', 2, 2),
            mobileModern: new ImageFile('/uploads/m.webp', 1, 1),
        );

        $this->assertEquals(ImageFile::placeholder(), $images->pickCover());
    }

    #[Test]
    public function it_shares_the_desktop_fallback_first(): void
    {
        $images = $this->images(desktopFallback: new ImageFile('/uploads/d.jpg', 2, 2), mobileFallback: new ImageFile('/uploads/m.jpg', 1, 1));

        $this->assertEquals(new ImageFile('/uploads/d.jpg', 2, 2), $images->pickShareImage());
    }

    #[Test]
    public function it_shares_the_mobile_fallback_without_a_desktop_one(): void
    {
        $images = $this->images(mobileFallback: new ImageFile('/uploads/m.jpg', 1, 1));

        $this->assertEquals(new ImageFile('/uploads/m.jpg', 1, 1), $images->pickShareImage());
    }

    #[Test]
    public function it_shares_no_image_without_a_fallback_and_never_the_placeholder(): void
    {
        $images = $this->images(
            desktopModern: new ImageFile('/uploads/d.webp', 2, 2),
            mobileModern: new ImageFile('/uploads/m.webp', 1, 1),
        );

        $this->assertNull($images->pickShareImage());
        $this->assertNull($this->images()->pickShareImage());
    }

    private function images(
        ?ImageFile $desktopModern = null,
        ?ImageFile $desktopFallback = null,
        ?ImageFile $mobileModern = null,
        ?ImageFile $mobileFallback = null,
    ): ArticleImages {
        return new ArticleImages(
            desktopModern: $desktopModern,
            desktopFallback: $desktopFallback,
            mobileModern: $mobileModern,
            mobileFallback: $mobileFallback,
        );
    }
}
