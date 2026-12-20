<?php

declare(strict_types=1);

namespace Tests\Repository;

use App\Models\SeedCategory;
use App\Models\SeedOptions;
use App\Models\SeedPlan;
use App\Repository\SeedRepository;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use App\Task\PlanSeedTask;
use DateTimeImmutable;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class SeedRepositoryTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
    }

    #[Test]
    public function it_reports_no_content_on_empty_tables(): void
    {
        $this->assertFalse($this->repository()->hasContent());
    }

    #[Test]
    public function it_reports_content_after_a_category(): void
    {
        $this->insertCategory('PHP');

        $this->assertTrue($this->repository()->hasContent());
    }

    #[Test]
    public function it_reports_content_after_an_article(): void
    {
        $this->insertArticle();

        $this->assertTrue($this->repository()->hasContent());
    }

    #[Test]
    public function it_reports_content_after_an_image_row(): void
    {
        $this->runQuery(
            "INSERT INTO images (model_type, model_id, variant, path, width, height) VALUES ('article', 1, 'desktop.fallback', '/uploads/articles/1.jpg', 1200, 750)",
        );

        $this->assertTrue($this->repository()->hasContent());
    }

    #[Test]
    public function it_stores_the_plan_rows(): void
    {
        $plan = $this->plan(categories: 3, articles: 10);

        $this->repository()->insertPlan($plan);

        $this->assertSame(3, $this->countRows('categories'));
        $this->assertSame(10, $this->countRows('articles'));
        $this->assertSame(40, $this->countRows('images'));
        $this->assertSame($this->countPlannedLinks($plan), $this->countRows('article_category'));
    }

    #[Test]
    public function it_stores_the_category_texts(): void
    {
        $plan = $this->plan(categories: 3, articles: 4);

        $this->repository()->insertPlan($plan);

        foreach ($plan->categories as $position => $category) {
            $row = $this->fetchExistingRow('SELECT name, slug, description FROM categories WHERE id = ?', [$position + 1]);
            $this->assertSame([$category->name, $category->slug, $category->description], [$row['name'], $row['slug'], $row['description']]);
        }
    }

    #[Test]
    public function it_stores_articles_with_their_fields_and_views(): void
    {
        $plan = $this->plan(categories: 3, articles: 6);

        $this->repository()->insertPlan($plan);

        foreach ($plan->articles as $index => $article) {
            $row = $this->fetchExistingRow('SELECT title, announce, content, views FROM articles WHERE id = ?', [$index + 1]);
            $this->assertSame([$article->title, $article->announce, $article->content, $article->views], [$row['title'], $row['announce'], $row['content'], (int)$row['views']]);
        }
    }

    #[Test]
    public function it_stores_the_planned_slug_of_every_article(): void
    {
        $plan = $this->plan(categories: 3, articles: 12);

        $this->repository()->insertPlan($plan);

        foreach ($plan->articles as $index => $article) {
            $this->assertSame($article->slug, $this->readArticleSlug($index + 1));
        }
    }

    #[Test]
    public function it_links_each_article_to_its_categories_with_the_same_date_and_views_on_every_link(): void
    {
        $plan = $this->plan(categories: 5, articles: 30);

        $this->repository()->insertPlan($plan);

        foreach ($plan->articles as $index => $article) {
            $rows = $this->fetchRows(
                'SELECT category_id, published_at, views FROM article_category WHERE article_id = ? ORDER BY category_id',
                [$index + 1],
            );
            $this->assertSame(
                array_map(static fn(int $position): int => $position + 1, $article->categoryPositions),
                array_map(static fn(array $row): int => (int)$row['category_id'], $rows),
            );
            foreach ($rows as $row) {
                $this->assertSame($article->publishedAt->format('Y-m-d H:i:s'), $row['published_at']);
                $this->assertSame($article->views, (int)$row['views']);
            }
        }
    }

    #[Test]
    public function it_stores_the_image_rows_against_the_article_id(): void
    {
        $plan = $this->plan(categories: 2, articles: 3);

        $this->repository()->insertPlan($plan);

        foreach ($plan->articles as $index => $article) {
            $rows = $this->fetchRows(
                'SELECT model_type, variant, path, width, height FROM images WHERE model_id = ? ORDER BY variant',
                [$index + 1],
            );
            $this->assertCount(4, $rows);
            /** @var array<string, array{string, int, int}> $expected */
            $expected = [];
            foreach ($article->images as $image) {
                $expected[$image->variant->value] = [$image->path, $image->width, $image->height];
            }
            foreach ($rows as $row) {
                $this->assertSame('article', $row['model_type']);
                $this->assertSame($expected[$row['variant']], [$row['path'], (int)$row['width'], (int)$row['height']]);
            }
        }
    }

    #[Test]
    public function it_rolls_everything_back_and_rethrows_when_a_row_fails(): void
    {
        $plan = $this->plan(categories: 2, articles: 5);
        $duplicate = new SeedPlan(
            categories: [$plan->categories[0], new SeedCategory(name: $plan->categories[0]->name, slug: $plan->categories[0]->slug, description: 'x')],
            articles: $plan->articles,
        );

        try {
            $this->repository()->insertPlan($duplicate);
            $this->fail('a duplicate category name must fail the insert');
        } catch (PDOException) {
            $this->assertSame([0, 0, 0, 0], $this->countAll());
        }
    }

    #[Test]
    public function it_uses_four_prepared_statements_whatever_the_plan_size(): void
    {
        $log = new RecordingQueryLog();
        $plan = $this->plan(categories: 4, articles: 40);

        $this->repository($log)->insertPlan($plan);

        $sqls = array_unique(array_map(static fn($entry): string => $entry->sql, $log->entries()));
        $this->assertCount(4, $sqls);
        $expectedExecutions = 4 + 40 + 160 + $this->countPlannedLinks($plan);
        $this->assertCount($expectedExecutions, $log->entries());
    }

    #[Test]
    public function it_empties_the_content_tables_and_restarts_the_ids(): void
    {
        $this->repository()->insertPlan($this->plan(categories: 3, articles: 10));
        $this->runQuery("INSERT INTO scheduled_commands (name, last_run_at) VALUES ('keep', '2026-01-01 00:00:00')");
        $migrations = $this->countRows('migrations');

        $this->repository()->clearAll();

        $this->assertSame([0, 0, 0, 0], $this->countAll());
        $this->assertSame(1, $this->countRows('scheduled_commands'));
        $this->assertSame($migrations, $this->countRows('migrations'));
        $this->assertFalse($this->repository()->hasContent());

        $this->repository()->insertPlan($this->plan(categories: 2, articles: 2));
        $this->assertSame(1, (int)$this->fetchValue('SELECT MIN(id) FROM categories'));
        $this->assertSame(1, (int)$this->fetchValue('SELECT MIN(id) FROM articles'));
        $this->assertSame(1, (int)$this->fetchValue('SELECT MIN(id) FROM images'));
    }

    private function repository(?RecordingQueryLog $log = null): SeedRepository
    {
        $container = $this->container();
        if ($log !== null) {
            $container->bind(QueryLog::class, static fn(): QueryLog => $log);
        }

        return $container->get(SeedRepository::class);
    }

    private function plan(int $categories, int $articles): SeedPlan
    {
        $options = new SeedOptions(categoryCount: $categories, articleCount: $articles, seed: 42, isFresh: false);

        return $this->getService(PlanSeedTask::class)->run($options, new DateTimeImmutable('2026-06-15 12:00:00'));
    }

    private function countPlannedLinks(SeedPlan $plan): int
    {
        return array_sum(array_map(static fn($article): int => count($article->categoryPositions), $plan->articles));
    }

    /**
     * @return list<int> counts of categories, articles, article_category, images
     */
    private function countAll(): array
    {
        return array_map($this->countRows(...), ['categories', 'articles', 'article_category', 'images']);
    }
}
