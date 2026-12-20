<?php

declare(strict_types=1);

namespace Tests\Repository;

use App\Models\Category;
use App\Repository\CategoryRepository;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use App\Ship\Http\NotFoundException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class CategoryRepositoryTest extends DatabaseTestCase
{
    private CategoryRepository $repository;
    private RecordingQueryLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->log = new RecordingQueryLog();
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);
        $this->repository = $container->get(CategoryRepository::class);
    }

    #[Test]
    public function it_finds_a_category_by_slug_with_all_fields(): void
    {
        $id = $this->insertCategory('PHP', 'php-slug');

        $category = $this->repository->findBySlugOrFail('php-slug');

        $this->assertEquals(new Category($id, 'PHP', 'php-slug', 'About PHP'), $category);
    }

    #[Test]
    public function it_throws_not_found_for_a_missing_slug_after_one_query(): void
    {
        $this->insertCategory('PHP');

        try {
            $this->repository->findBySlugOrFail('nope');
            $this->fail('NotFoundException expected');
        } catch (NotFoundException) {
            $this->assertCount(1, $this->log->entries());
        }
    }

    #[Test]
    public function it_finds_the_right_category_among_several_slugs(): void
    {
        $this->insertCategory('PHP');
        $second = $this->insertCategory('Travel');

        $this->assertSame($second, $this->repository->findBySlugOrFail('travel')->id);
    }

    #[Test]
    public function it_matches_an_upper_case_slug_because_the_collation_is_case_insensitive(): void
    {
        $id = $this->insertCategory('PHP', 'php');

        $this->assertSame($id, $this->repository->findBySlugOrFail('PHP')->id);
    }

    #[Test]
    public function it_finds_categories_of_an_article_ordered_by_name(): void
    {
        $zeta = $this->insertCategory('Zeta');
        $alpha = $this->insertCategory('Alpha');
        $mid = $this->insertCategory('Mid');
        $unlinked = $this->insertCategory('Unlinked');
        $article = $this->insertArticle();
        foreach ([$zeta, $alpha, $mid] as $categoryId) {
            $this->linkArticle($article, $categoryId, '2024-01-01 00:00:00');
        }

        $categories = $this->repository->findByArticleId($article);

        $this->assertSame([$alpha, $mid, $zeta], array_map(static fn(Category $c): int => $c->id, $categories));
        $this->assertNotContains($unlinked, array_map(static fn(Category $c): int => $c->id, $categories));
        $this->assertEquals(new Category($alpha, 'Alpha', 'alpha', 'About Alpha'), $categories[0]);
    }

    #[Test]
    public function it_excludes_categories_linked_only_to_other_articles(): void
    {
        $mine = $this->insertCategory('Mine');
        $theirs = $this->insertCategory('Theirs');
        $article = $this->insertArticle();
        $other = $this->insertArticle();
        $this->linkArticle($article, $mine, '2024-01-01 00:00:00');
        $this->linkArticle($other, $theirs, '2024-01-01 00:00:00');

        $categories = $this->repository->findByArticleId($article);

        $this->assertSame([$mine], array_map(static fn(Category $c): int => $c->id, $categories));
    }

    #[Test]
    public function it_returns_an_empty_list_for_an_article_without_links(): void
    {
        $this->insertCategory('PHP');
        $article = $this->insertArticle();

        $this->assertSame([], $this->repository->findByArticleId($article));
    }

    #[Test]
    public function it_returns_an_empty_list_for_a_missing_article(): void
    {
        $this->assertSame([], $this->repository->findByArticleId(9999));
    }

    #[Test]
    public function it_issues_one_statement_per_method(): void
    {
        $id = $this->insertCategory('PHP');
        $article = $this->insertArticle();
        $this->linkArticle($article, $id, '2024-01-01 00:00:00');

        $this->repository->findBySlugOrFail('php');
        $this->assertCount(1, $this->log->entries());

        $this->repository->findByArticleId($article);
        $this->assertCount(2, $this->log->entries());
    }

    #[Test]
    public function it_finds_no_categories_with_articles_in_an_empty_database(): void
    {
        $this->assertSame([], $this->repository->findWithArticles(20));
    }

    #[Test]
    public function it_finds_only_categories_with_articles_ordered_by_id(): void
    {
        $first = $this->insertCategory('Zeta');
        $this->insertCategory('Empty');
        $third = $this->insertCategory('Alpha');
        $article = $this->insertArticle();
        $this->linkArticle($article, $third, '2024-01-01 00:00:00');
        $this->linkArticle($article, $first, '2024-01-01 00:00:00');
        $this->linkArticle($this->insertArticle('b'), $first, '2024-01-02 00:00:00');

        $categories = $this->repository->findWithArticles(20);

        $this->assertSame([$first, $third], array_map(static fn(Category $c): int => $c->id, $categories));
        $this->assertEquals(new Category($first, 'Zeta', 'zeta', 'About Zeta'), $categories[0]);
    }

    #[Test]
    public function it_honours_the_limit_of_categories_with_articles(): void
    {
        $ids = [];
        foreach (['A', 'B', 'C'] as $name) {
            $ids[] = $this->insertCategory($name);
            $this->linkArticle($this->insertArticle($name), end($ids), '2024-01-01 00:00:00');
        }

        $categories = $this->repository->findWithArticles(2);

        $this->assertSame(array_slice($ids, 0, 2), array_map(static fn(Category $c): int => $c->id, $categories));
    }

    #[Test]
    public function it_counts_zero_categories_in_an_empty_table(): void
    {
        $this->assertSame(0, $this->repository->countAll());
    }

    #[Test]
    public function it_counts_all_categories(): void
    {
        $this->insertCategory('A');
        $this->insertCategory('B');
        $this->insertCategory('C');

        $this->assertSame(3, $this->repository->countAll());
    }

    #[Test]
    public function it_lists_category_slugs_ordered_by_slug_in_pages(): void
    {
        foreach (['delta', 'alpha', 'charlie', 'bravo', 'echo'] as $slug) {
            $this->insertCategory(strtoupper($slug), $slug);
        }

        $this->assertSame(['alpha', 'bravo'], $this->repository->findSlugsPage(2, 0));
        $this->assertSame(['charlie', 'delta'], $this->repository->findSlugsPage(2, 2));
        $this->assertSame(['echo'], $this->repository->findSlugsPage(2, 4));
    }

    #[Test]
    public function it_returns_no_slugs_for_an_offset_past_the_end(): void
    {
        $this->insertCategory('A', 'a');

        $this->assertSame([], $this->repository->findSlugsPage(5, 10));
    }

    #[Test]
    public function it_returns_no_slugs_without_categories(): void
    {
        $this->assertSame([], $this->repository->findSlugsPage(5, 0));
    }
}
