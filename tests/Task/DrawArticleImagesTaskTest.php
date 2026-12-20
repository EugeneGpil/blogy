<?php

declare(strict_types=1);

namespace Tests\Task;

use App\Enum\ImageVariant;
use App\Models\SeedArticle;
use App\Models\SeedImage;
use App\Models\SeedOptions;
use App\Task\DrawArticleImagesTask;
use App\Task\PlanSeedTask;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;
use Tests\Support\TemporaryRoot;

final class DrawArticleImagesTaskTest extends ServiceTestCase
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
    public function it_writes_four_files_per_article_and_returns_the_count(): void
    {
        $written = $this->draw($this->plannedArticles(2));

        $this->assertSame(8, $written);
        $this->assertCount(8, $this->root->listArticleFiles());
    }

    #[Test]
    public function it_writes_jpeg_and_webp_files_with_the_variant_sizes(): void
    {
        $this->draw($this->plannedArticles(1));
        $directory = $this->root->getArticlesDirectory();

        $this->assertImage("$directory/1-desktop.fallback.jpg", 'image/jpeg', 1200, 750);
        $this->assertImage("$directory/1-mobile.fallback.jpg", 'image/jpeg', 600, 375);
        $this->assertImage("$directory/1-desktop.modern.webp", 'image/webp', 1200, 750);
        $this->assertImage("$directory/1-mobile.modern.webp", 'image/webp', 600, 375);
    }

    #[Test]
    public function it_writes_identical_bytes_for_the_same_plan_twice(): void
    {
        $articles = $this->plannedArticles(2);
        $this->draw($articles);
        $first = $this->hashFiles($this->root);

        $other = new TemporaryRoot();
        try {
            $this->draw($articles, $other);
            $second = $this->hashFiles($other);
        } finally {
            $other->remove();
        }

        $this->assertSame($first, $second);
    }

    #[Test]
    public function it_creates_a_missing_uploads_folder(): void
    {
        $this->assertDirectoryDoesNotExist($this->root->getUploadsDirectory());

        $this->draw($this->plannedArticles(1));

        $this->assertDirectoryExists($this->root->getArticlesDirectory());
    }

    #[Test]
    public function it_writes_nothing_for_an_empty_list(): void
    {
        $this->assertSame(0, $this->draw([]));
        $this->assertSame([], $this->root->listArticleFiles());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function hostilePaths(): array
    {
        return [
            'parent segment' => ['/uploads/articles/../x.jpg'],
            'sibling folder' => ['/uploads/other/1.jpg'],
            'absolute system path' => ['/etc/blogy-test.jpg'],
            'nested parent segments' => ['/uploads/articles/../../x.jpg'],
        ];
    }

    #[Test]
    #[DataProvider('hostilePaths')]
    public function it_rejects_an_image_path_outside_the_articles_folder(string $path): void
    {
        $article = $this->withImagePath($this->plannedArticles(1)[0], $path);

        try {
            $this->draw([$article]);
            $this->fail('a path outside /uploads/articles/ must be refused');
        } catch (InvalidArgumentException) {
            $this->assertFileDoesNotExist($this->root->getUploadsDirectory() . '/x.jpg');
            $this->assertFileDoesNotExist($this->root->getPath() . '/public/x.jpg');
            $this->assertFileDoesNotExist($this->root->getUploadsDirectory() . '/other/1.jpg');
            $this->assertFileDoesNotExist('/etc/blogy-test.jpg');
        }
    }

    /**
     * @param list<SeedArticle> $articles
     * @param ?TemporaryRoot $root
     * @return int
     */
    private function draw(array $articles, ?TemporaryRoot $root = null): int
    {
        $container = $this->newContainer();
        $this->bindPaths($container, ($root ?? $this->root)->getPath(), 'database/migrations', 'templates', 'var/smarty/compile');

        return $container->get(DrawArticleImagesTask::class)->run($articles);
    }

    /**
     * @return list<SeedArticle>
     */
    private function plannedArticles(int $count): array
    {
        $options = new SeedOptions(categoryCount: 2, articleCount: $count, seed: 42, isFresh: false);

        return $this->getService(PlanSeedTask::class)->run($options, new DateTimeImmutable('2026-06-15 12:00:00'))->articles;
    }

    private function withImagePath(SeedArticle $article, string $path): SeedArticle
    {
        return new SeedArticle(
            number: $article->number,
            slug: $article->slug,
            title: $article->title,
            announce: $article->announce,
            content: $article->content,
            views: $article->views,
            publishedAt: $article->publishedAt,
            categoryPositions: $article->categoryPositions,
            gradientStart: $article->gradientStart,
            gradientEnd: $article->gradientEnd,
            images: [new SeedImage(variant: ImageVariant::DesktopFallback, path: $path, width: 1200, height: 750)],
        );
    }

    private function assertImage(string $file, string $mime, int $width, int $height): void
    {
        $this->assertFileExists($file);
        $info = getimagesize($file);
        $this->assertNotFalse($info, "$file is not an image");
        $this->assertSame($mime, $info['mime']);
        $this->assertSame([$width, $height], [$info[0], $info[1]]);
    }

    /**
     * @return array<string, string>
     */
    private function hashFiles(TemporaryRoot $root): array
    {
        $hashes = [];
        foreach ($root->listArticleFiles() as $name) {
            $hashes[$name] = (string)md5_file($root->getArticlesDirectory() . "/$name");
        }

        return $hashes;
    }
}
