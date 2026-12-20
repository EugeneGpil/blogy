<?php

declare(strict_types=1);

namespace Tests\Factory;

use App\Factory\ArticleFactory;
use App\Models\ArticleImages;
use App\Models\ImageFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class ArticleFactoryTest extends ServiceTestCase
{
    #[Test]
    public function it_builds_a_card_with_valid_paths_unchanged(): void
    {
        $card = $this->factory()->createCard($this->row());

        $this->assertEquals(new ImageFile('/uploads/dm.webp', 1200, 750), $card->images->desktopModern);
        $this->assertEquals(new ImageFile('/uploads/df.jpg', 1201, 751), $card->images->desktopFallback);
        $this->assertEquals(new ImageFile('/uploads/mm.webp', 600, 375), $card->images->mobileModern);
        $this->assertEquals(new ImageFile('/uploads/mf.jpg', 601, 376), $card->images->mobileFallback);
    }

    #[Test]
    public function it_builds_a_detail_with_valid_paths_unchanged(): void
    {
        $detail = $this->factory()->createDetail($this->row() + ['content' => 'Body', 'views' => 3]);

        $this->assertEquals(new ImageFile('/uploads/dm.webp', 1200, 750), $detail->images->desktopModern);
        $this->assertEquals(new ImageFile('/uploads/df.jpg', 1201, 751), $detail->images->desktopFallback);
        $this->assertEquals(new ImageFile('/uploads/mm.webp', 600, 375), $detail->images->mobileModern);
        $this->assertEquals(new ImageFile('/uploads/mf.jpg', 601, 376), $detail->images->mobileFallback);
    }

    #[Test]
    public function it_gives_null_variants_for_null_paths(): void
    {
        $row = $this->row(['dm_path' => null, 'dm_width' => null, 'dm_height' => null, 'mf_path' => null, 'mf_width' => null, 'mf_height' => null]);

        $images = $this->factory()->createCard($row)->images;

        $this->assertNull($images->desktopModern);
        $this->assertNull($images->mobileFallback);
        $this->assertNotNull($images->desktopFallback);
        $this->assertNotNull($images->mobileModern);
    }

    #[Test]
    #[DataProvider('variantPrefixes')]
    public function it_drops_only_the_invalid_card_variant(string $prefix, string $property): void
    {
        $images = $this->factory()->createCard($this->row(["{$prefix}_path" => '/uploads/a.jpg, /evil.jpg 2x']))->images;

        $this->assertNull($images->$property);
        $this->assertSame(3, $this->countVariants($images));
    }

    #[Test]
    #[DataProvider('variantPrefixes')]
    public function it_drops_only_the_invalid_detail_variant(string $prefix, string $property): void
    {
        $row = $this->row(["{$prefix}_path" => '/uploads/%2e%2e/images/placeholder.svg']) + ['content' => 'Body', 'views' => 3];

        $images = $this->factory()->createDetail($row)->images;

        $this->assertNull($images->$property);
        $this->assertSame(3, $this->countVariants($images));
    }

    #[Test]
    public function it_gives_no_variants_when_every_path_is_invalid(): void
    {
        $row = $this->row(['dm_path' => '/a,b', 'df_path' => '//evil.com/x.jpg', 'mm_path' => '/uploads/../x', 'mf_path' => '']);

        $this->assertSame(0, $this->countVariants($this->factory()->createCard($row)->images));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function variantPrefixes(): array
    {
        return [
            'desktop modern' => ['dm', 'desktopModern'],
            'desktop fallback' => ['df', 'desktopFallback'],
            'mobile modern' => ['mm', 'mobileModern'],
            'mobile fallback' => ['mf', 'mobileFallback'],
        ];
    }

    private function factory(): ArticleFactory
    {
        return $this->getService(ArticleFactory::class);
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private function row(array $override = []): array
    {
        return $override + [
            'id' => 7,
            'slug' => 'title',
            'title' => 'Title',
            'announce' => 'Announce',
            'published_at' => '2024-01-01 00:00:00',
            'dm_path' => '/uploads/dm.webp', 'dm_width' => 1200, 'dm_height' => 750,
            'df_path' => '/uploads/df.jpg', 'df_width' => 1201, 'df_height' => 751,
            'mm_path' => '/uploads/mm.webp', 'mm_width' => 600, 'mm_height' => 375,
            'mf_path' => '/uploads/mf.jpg', 'mf_width' => 601, 'mf_height' => 376,
        ];
    }

    private function countVariants(ArticleImages $images): int
    {
        return count(array_filter([
            $images->desktopModern,
            $images->desktopFallback,
            $images->mobileModern,
            $images->mobileFallback,
        ]));
    }
}
