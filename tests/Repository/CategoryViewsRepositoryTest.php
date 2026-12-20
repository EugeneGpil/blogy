<?php

declare(strict_types=1);

namespace Tests\Repository;

use App\Repository\CategoryViewsRepository;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class CategoryViewsRepositoryTest extends DatabaseTestCase
{
    private CategoryViewsRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->repository = $this->container()->get(CategoryViewsRepository::class);
    }

    #[Test]
    public function it_finds_zero_as_the_max_article_id_when_there_are_no_articles(): void
    {
        $this->assertSame(0, $this->repository->findMaxArticleId());
    }

    #[Test]
    public function it_finds_the_highest_article_id(): void
    {
        $this->insertArticleWithId(3, 0);
        $this->insertArticleWithId(40, 0);
        $this->insertArticleWithId(7, 0);

        $this->assertSame(40, $this->repository->findMaxArticleId());
    }

    #[Test]
    public function it_excludes_the_lower_bound_and_includes_the_upper_bound(): void
    {
        $category = $this->insertCategory('PHP');
        foreach ([1, 2, 3] as $id) {
            $this->insertArticleWithId($id, 9);
            $this->linkWithViews($id, $category, 0);
        }

        $changed = $this->repository->syncRange(1, 2);

        $this->assertSame(1, $changed);
        $this->assertSame([1 => 0, 2 => 9, 3 => 0], $this->linkViewsByArticle());
    }

    #[Test]
    public function it_counts_only_rows_whose_value_changed(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 5);
        $this->insertArticleWithId(2, 5);
        $this->linkWithViews(1, $category, 5);
        $this->linkWithViews(2, $category, 0);

        $this->assertSame(1, $this->repository->syncRange(0, 10));
        $this->assertSame(0, $this->repository->syncRange(0, 10));
    }

    #[Test]
    public function it_returns_zero_for_an_empty_range(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 5);
        $this->linkWithViews(1, $category, 0);

        $this->assertSame(0, $this->repository->syncRange(5, 5));
        $this->assertSame([1 => 0], $this->linkViewsByArticle());
    }

    private function insertArticleWithId(int $id, int $views): void
    {
        $this->pdo()
            ->prepare('INSERT INTO articles (id, title, slug, announce, content, views) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$id, "Article $id", "article-$id", 'Announce', 'Content', $views]);
    }

    private function linkWithViews(int $articleId, int $categoryId, int $views): void
    {
        $this->pdo()
            ->prepare('INSERT INTO article_category (article_id, category_id, published_at, views) VALUES (?, ?, ?, ?)')
            ->execute([$articleId, $categoryId, '2024-01-02 03:04:05', $views]);
    }

    /**
     * @return array<int, int>
     */
    private function linkViewsByArticle(): array
    {
        $map = [];
        foreach ($this->fetchRows('SELECT article_id, views FROM article_category ORDER BY article_id') as $row) {
            $map[(int)$row['article_id']] = (int)$row['views'];
        }

        return $map;
    }
}
