<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\ImageFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ImageFileTest extends TestCase
{
    #[Test]
    public function it_builds_the_placeholder(): void
    {
        $placeholder = ImageFile::placeholder();

        $this->assertSame('/images/placeholder.svg', $placeholder->path);
        $this->assertSame(1200, $placeholder->width);
        $this->assertSame(750, $placeholder->height);
    }

    #[Test]
    public function it_exposes_the_contract_constants(): void
    {
        $this->assertSame('/uploads/', ImageFile::PUBLIC_UPLOADS_PREFIX);
        $this->assertSame('/images/placeholder.svg', ImageFile::PLACEHOLDER_PATH);
        $this->assertSame(1200, ImageFile::PLACEHOLDER_WIDTH);
        $this->assertSame(750, ImageFile::PLACEHOLDER_HEIGHT);
    }

    #[Test]
    #[DataProvider('validPaths')]
    public function it_accepts_a_public_upload_path(string $path): void
    {
        $this->assertTrue(ImageFile::isPublicUploadPath($path));
    }

    #[Test]
    #[DataProvider('invalidPaths')]
    public function it_rejects_an_unsafe_path(string $path): void
    {
        $this->assertFalse(ImageFile::isPublicUploadPath($path));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validPaths(): array
    {
        return [
            'seeded desktop modern' => ['/uploads/articles/1-desktop.modern.webp'],
            'flat file' => ['/uploads/a.jpg'],
            'trailing slash' => ['/uploads/a/'],
            'dots inside a name' => ['/uploads/a..b.jpg'],
            'single dot segment' => ['/uploads/x/./y.jpg'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidPaths(): array
    {
        return [
            'prefix only' => ['/uploads/'],
            'prefix without slash' => ['/uploads'],
            'empty' => [''],
            'relative' => ['uploads/a.jpg'],
            'other folder' => ['/other/a.jpg'],
            'srcset injection' => ['/uploads/a.jpg, /evil.jpg 2x'],
            'comma' => ['/uploads/a,b.jpg'],
            'space' => ['/uploads/a b.jpg'],
            'tab' => ["/uploads/a\tb.jpg"],
            'line feed' => ["/uploads/a\nb.jpg"],
            'carriage return' => ["/uploads/a\rb.jpg"],
            'nul' => ["/uploads/a\0b.jpg"],
            'zero width space' => ["/uploads/a\u{200B}b.jpg"],
            'no-break space' => ["/uploads/a\u{00A0}b.jpg"],
            'line separator' => ["/uploads/a\u{2028}b.jpg"],
            'trailing line feed' => ["/uploads/a.jpg\n"],
            'parent segment' => ['/uploads/../etc/x'],
            'inner parent segment' => ['/uploads/a/../b.jpg'],
            'bare parent' => ['/uploads/..'],
            'protocol relative' => ['//evil.com/uploads/a.jpg'],
            'absolute url' => ['https://evil.com/uploads/a.jpg'],
            'encoded parent' => ['/uploads/%2e%2e/images/placeholder.svg'],
            'encoded space' => ['/uploads/a%20b.jpg'],
            'backslash traversal' => ['/uploads/..\\..\\css/app.css'],
            'backslash' => ['/uploads/a\\b.jpg'],
            'query' => ['/uploads/a?b=1'],
            'fragment' => ['/uploads/a#b'],
            'invalid utf-8' => ["/uploads/\xff.jpg"],
        ];
    }
}
