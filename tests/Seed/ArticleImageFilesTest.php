<?php

declare(strict_types=1);

namespace Tests\Seed;

use App\Seed\ArticleImageFiles;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\ServiceTestCase;
use Tests\Support\TemporaryRoot;

final class ArticleImageFilesTest extends ServiceTestCase
{
    private TemporaryRoot $root;

    protected function setUp(): void
    {
        $this->root = new TemporaryRoot();
    }

    protected function tearDown(): void
    {
        $this->root->remove();
    }

    #[Test]
    public function it_keeps_the_public_prefix_under_uploads_articles(): void
    {
        $this->assertSame('/uploads/articles/', ArticleImageFiles::PUBLIC_PREFIX);
    }

    #[Test]
    public function it_deletes_jpg_and_webp_files_and_returns_their_count(): void
    {
        $this->root->writeArticleFile('1-desktop.fallback.jpg');
        $this->root->writeArticleFile('1-desktop.modern.webp');
        $this->root->writeArticleFile('2-mobile.fallback.jpg');

        $this->assertSame(3, $this->files()->deleteAll());
        $this->assertSame([], $this->root->listArticleFiles());
    }

    #[Test]
    public function it_keeps_every_other_file(): void
    {
        $this->root->writeArticleFile('.gitkeep');
        $this->root->writeArticleFile('notes.txt');
        $this->root->writeArticleFile('photo.png');
        $this->root->writeArticleFile('a.jpg.bak');
        $this->root->writeArticleFile('1-x.jpg');

        $this->assertSame(1, $this->files()->deleteAll());
        $this->assertSame(['.gitkeep', 'a.jpg.bak', 'notes.txt', 'photo.png'], $this->root->listArticleFiles());
    }

    #[Test]
    public function it_returns_zero_for_a_missing_folder(): void
    {
        $this->assertSame(0, $this->files()->deleteAll());
    }

    #[Test]
    public function it_does_not_touch_files_beside_the_articles_folder(): void
    {
        $this->root->createArticlesDirectory();
        $beside = $this->root->getUploadsDirectory() . '/beside.jpg';
        file_put_contents($beside, 'x');

        $this->files()->deleteAll();

        $this->assertFileExists($beside);
    }

    #[Test]
    public function it_does_not_delete_the_target_of_a_symlink_named_like_an_image(): void
    {
        $this->root->createArticlesDirectory();
        $outside = $this->root->getPath() . '/outside.jpg';
        file_put_contents($outside, 'precious');
        symlink($outside, $this->root->getArticlesDirectory() . '/evil.jpg');

        $this->files()->deleteAll();

        $this->assertFileExists($outside);
        $this->assertSame('precious', file_get_contents($outside));
    }

    #[Test]
    public function it_does_not_follow_a_symlinked_folder_inside_the_articles_folder(): void
    {
        $this->root->createArticlesDirectory();
        $outsideDirectory = $this->root->getPath() . '/elsewhere';
        mkdir($outsideDirectory);
        file_put_contents("$outsideDirectory/keep.jpg", 'precious');
        symlink($outsideDirectory, $this->root->getArticlesDirectory() . '/linked');

        $this->files()->deleteAll();

        $this->assertFileExists("$outsideDirectory/keep.jpg");
    }

    #[Test]
    public function it_does_not_delete_through_a_symlinked_articles_folder(): void
    {
        $outsideDirectory = $this->root->getPath() . '/elsewhere';
        mkdir($outsideDirectory);
        file_put_contents("$outsideDirectory/keep.jpg", 'precious');
        mkdir($this->root->getUploadsDirectory(), 0777, true);
        symlink($outsideDirectory, $this->root->getArticlesDirectory());

        try {
            $this->files()->deleteAll();
        } catch (RuntimeException) {
        }

        $this->assertFileExists("$outsideDirectory/keep.jpg");
    }

    #[Test]
    public function it_throws_when_a_file_cannot_be_deleted(): void
    {
        if (posix_geteuid() === 0) {
            $this->markTestSkipped('root ignores directory permissions');
        }
        $this->root->writeArticleFile('1-a.jpg');
        chmod($this->root->getArticlesDirectory(), 0555);

        $this->expectException(RuntimeException::class);

        $this->files()->deleteAll();
    }

    #[Test]
    public function it_resolves_a_public_path_to_a_file_in_the_articles_folder(): void
    {
        $this->assertSame(
            $this->root->getArticlesDirectory() . '/1-desktop.modern.webp',
            $this->files()->resolveFile('/uploads/articles/1-desktop.modern.webp'),
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function foreignPaths(): array
    {
        return [
            'subfolder' => ['/uploads/articles/sub/1.jpg'],
            'traversal' => ['/uploads/articles/../secret.jpg'],
            'double dot name' => ['/uploads/articles/..'],
            'folder only' => ['/uploads/articles/'],
            'other folder' => ['/uploads/other/1.jpg'],
            'relative' => ['uploads/articles/1.jpg'],
            'empty' => [''],
        ];
    }

    #[Test]
    #[DataProvider('foreignPaths')]
    public function it_refuses_a_public_path_outside_the_articles_folder(string $publicPath): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->files()->resolveFile($publicPath);
    }

    #[Test]
    public function it_keeps_files_with_an_uppercase_extension(): void
    {
        $this->root->writeArticleFile('1-x.JPG');
        $this->root->writeArticleFile('2-x.jpg');

        $this->assertSame(1, $this->files()->deleteAll());
        $this->assertSame(['1-x.JPG'], $this->root->listArticleFiles());
    }

    #[Test]
    public function it_writes_a_file_and_creates_the_missing_folder(): void
    {
        $file = $this->files()->resolveFile('/uploads/articles/7-a.jpg');

        $this->files()->write($file, 'bytes');

        $this->assertSame('bytes', file_get_contents($file));
    }

    private function files(): ArticleImageFiles
    {
        $container = $this->newContainer();
        $this->bindPaths($container, $this->root->getPath(), 'database/migrations', 'templates', 'var/smarty/compile');

        return $container->get(ArticleImageFiles::class);
    }
}
