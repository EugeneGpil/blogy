<?php

declare(strict_types=1);

namespace Tests\Action;

use App\Action\SeedBlogAction;
use App\Models\SeedOptions;
use DateTimeImmutable;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Ship\Database\DatabaseTestCase;
use Tests\Support\TemporaryRoot;

final class SeedBlogActionTest extends DatabaseTestCase
{
    private TemporaryRoot $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = new TemporaryRoot();
        $this->migrateOk();
    }

    protected function tearDown(): void
    {
        $this->root->remove();
        parent::tearDown();
    }

    #[Test]
    public function it_seeds_the_defaults_into_an_empty_database(): void
    {
        $result = $this->action()->seedIntoEmpty($this->options(5, 60, 42), $this->now());

        $this->assertSame([5, 60, 240], [$result->categoryCount, $result->articleCount, $result->imageCount]);
        $this->assertGreaterThanOrEqual(0, $result->seconds);
        $this->assertSame(5, $this->countRows('categories'));
        $this->assertSame(60, $this->countRows('articles'));
        $this->assertSame(240, $this->countRows('images'));
        $this->assertCount(240, $this->root->listArticleFiles());
    }

    #[Test]
    public function it_leaves_exactly_one_category_without_articles(): void
    {
        $this->action()->seedIntoEmpty($this->options(5, 60, 42), $this->now());

        $empty = $this->fetchValue('SELECT COUNT(*) FROM categories c WHERE NOT EXISTS (SELECT 1 FROM article_category ac WHERE ac.category_id = c.id)');

        $this->assertSame(1, (int)$empty);
    }

    #[Test]
    public function it_refuses_a_non_empty_database_and_changes_nothing(): void
    {
        $this->insertCategory('Existing');
        $this->root->writeArticleFile('keep.jpg');

        try {
            $this->action()->seedIntoEmpty($this->options(2, 3, 1), $this->now());
            $this->fail('a non-empty database must be refused');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('--fresh', $e->getMessage());
        }

        $this->assertSame(1, $this->countRows('categories'));
        $this->assertSame(0, $this->countRows('articles'));
        $this->assertSame(['keep.jpg'], $this->root->listArticleFiles());
    }

    #[Test]
    public function it_replaces_the_rows_and_the_files_of_a_filled_blog(): void
    {
        $this->action()->seedIntoEmpty($this->options(2, 3, 1), $this->now());
        $this->root->writeArticleFile('stale.jpg');
        $this->root->writeArticleFile('stale.webp');

        $result = $this->action()->replaceContent($this->options(3, 5, 2), $this->now());

        $this->assertSame([3, 5, 20], [$result->categoryCount, $result->articleCount, $result->imageCount]);
        $this->assertSame([3, 5, 20], [$this->countRows('categories'), $this->countRows('articles'), $this->countRows('images')]);
        $this->assertCount(20, $this->root->listArticleFiles());
        $this->assertNotContains('stale.jpg', $this->root->listArticleFiles());
        $this->assertSame(1, (int)$this->fetchValue('SELECT MIN(id) FROM articles'));
    }

    #[Test]
    public function it_gives_the_same_result_on_an_empty_blog_as_a_clean_seed(): void
    {
        $result = $this->action()->replaceContent($this->options(2, 4, 9), $this->now());

        $this->assertSame([2, 4, 16], [$result->categoryCount, $result->articleCount, $result->imageCount]);
        $this->assertSame(1, (int)$this->fetchValue('SELECT MIN(id) FROM articles'));
    }

    #[Test]
    public function it_gives_identical_titles_and_links_for_the_same_seed_twice(): void
    {
        $this->action()->replaceContent($this->options(4, 20, 7), $this->now());
        $first = [$this->titles(), $this->links()];

        $this->action()->replaceContent($this->options(4, 20, 7), $this->now());

        $this->assertSame($first, [$this->titles(), $this->links()]);
    }

    #[Test]
    public function it_gives_different_titles_for_different_seeds(): void
    {
        $this->action()->replaceContent($this->options(4, 20, 7), $this->now());
        $first = $this->titles();

        $this->action()->replaceContent($this->options(4, 20, 8), $this->now());

        $this->assertNotSame($first, $this->titles());
    }

    #[Test]
    public function it_refuses_a_second_plain_seed_and_keeps_the_first_content(): void
    {
        $this->action()->seedIntoEmpty($this->options(2, 3, 1), $this->now());
        $titles = $this->titles();

        try {
            $this->action()->seedIntoEmpty($this->options(2, 3, 2), $this->now());
            $this->fail('a filled blog must refuse a plain seed');
        } catch (RuntimeException) {
            $this->assertSame($titles, $this->titles());
            $this->assertCount(12, $this->root->listArticleFiles());
        }
    }

    #[Test]
    public function it_rolls_the_database_back_when_an_insert_fails(): void
    {
        $this->runQuery('ALTER TABLE images ADD CONSTRAINT chk_never CHECK (width < 0)');

        try {
            $this->action()->seedIntoEmpty($this->options(2, 3, 1), $this->now());
            $this->fail('the failing insert must propagate');
        } catch (PDOException) {
            $this->assertSame([0, 0, 0, 0], [$this->countRows('categories'), $this->countRows('articles'), $this->countRows('article_category'), $this->countRows('images')]);
        }
    }

    private function action(): SeedBlogAction
    {
        $container = $this->container();
        $this->bindPaths($container, $this->root->getPath(), 'database/migrations', 'templates', 'var/smarty/compile');

        return $container->get(SeedBlogAction::class);
    }

    private function options(int $categories, int $articles, int $seed): SeedOptions
    {
        return new SeedOptions(categoryCount: $categories, articleCount: $articles, seed: $seed, isFresh: false);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-06-15 12:00:00');
    }

    /**
     * @return list<string>
     */
    private function titles(): array
    {
        return array_column($this->fetchRows('SELECT title FROM articles ORDER BY id'), 'title');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function links(): array
    {
        return $this->fetchRows('SELECT article_id, category_id, published_at, views FROM article_category ORDER BY article_id, category_id');
    }
}
