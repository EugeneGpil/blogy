<?php

declare(strict_types=1);

namespace Tests\Command;

use App\Action\SyncCategoryViewsAction;
use App\Command\SyncCategoryViewsCommand;
use App\Repository\CategoryViewsRepository;
use App\Ship\Console\Input;
use App\Ship\Container;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class SyncCategoryViewsCommandTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
    }

    #[Test]
    public function it_is_named_category_views_sync(): void
    {
        $this->assertSame('category-views:sync', SyncCategoryViewsCommand::NAME);
    }

    #[Test]
    public function it_reports_the_rows_synced_on_the_output_lines(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 5);
        $this->link(1, $category, 0);

        $result = $this->command()->run($this->input());

        $this->assertSame(['category-views: 1 rows synced'], $result->outputLines);
        $this->assertSame([], $result->errorLines);
        $this->assertSame(0, $result->exitCode());
        $this->assertSame([1 => [$category => 5]], $this->linkViews());
    }

    #[Test]
    public function it_changes_nothing_when_there_are_no_articles(): void
    {
        $this->assertSame(['category-views: 0 rows synced'], $this->syncOutput());
    }

    #[Test]
    public function it_changes_nothing_on_a_second_run(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 5);
        $this->link(1, $category, 0);
        $command = $this->command();
        $command->run($this->input());

        $this->assertSame(['category-views: 0 rows synced'], $command->run($this->input())->outputLines);
    }

    #[Test]
    public function it_corrects_a_link_that_is_above_the_article(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 5);
        $this->link(1, $category, 7);

        $this->assertSame(['category-views: 1 rows synced'], $this->syncOutput());
        $this->assertSame([1 => [$category => 5]], $this->linkViews());
    }

    #[Test]
    public function it_updates_every_link_of_an_article_in_several_categories(): void
    {
        $first = $this->insertCategory('PHP');
        $second = $this->insertCategory('Go');
        $third = $this->insertCategory('Rust');
        $this->insertArticleWithId(1, 8);
        foreach ([$first, $second, $third] as $category) {
            $this->link(1, $category, 0);
        }

        $this->assertSame(['category-views: 3 rows synced'], $this->syncOutput());
        $this->assertSame([1 => [$first => 8, $second => 8, $third => 8]], $this->linkViews());
    }

    #[Test]
    public function it_ignores_an_article_without_links(): void
    {
        $this->insertArticleWithId(1, 5);

        $this->assertSame(['category-views: 0 rows synced'], $this->syncOutput());
        $this->assertSame(0, $this->countRows('article_category'));
    }

    #[Test]
    public function it_picks_up_a_later_change_on_the_next_run_regardless_of_the_schedule(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 5);
        $this->link(1, $category, 0);
        $command = $this->command();
        $command->run($this->input());
        $this->pdo()->exec('UPDATE articles SET views = views + 1 WHERE id = 1');

        $this->assertSame(['category-views: 1 rows synced'], $command->run($this->input())->outputLines);
        $this->assertSame([1 => [$category => 6]], $this->linkViews());
    }

    #[Test]
    public function it_syncs_every_article_across_batch_boundaries_without_skipping_or_doubling(): void
    {
        $category = $this->insertCategory('PHP');
        for ($id = 1; $id <= 7; $id++) {
            $this->insertArticleWithId($id, $id * 10);
            $this->link($id, $category, 0);
        }

        $this->assertSame(['category-views: 7 rows synced'], $this->syncOutputWithBatchSize(2));
        $expected = [];
        for ($id = 1; $id <= 7; $id++) {
            $expected[$id] = [$category => $id * 10];
        }
        $this->assertSame($expected, $this->linkViews());
    }

    #[Test]
    public function it_handles_gaps_in_article_ids(): void
    {
        $category = $this->insertCategory('PHP');
        foreach ([1, 50, 51] as $id) {
            $this->insertArticleWithId($id, $id);
            $this->link($id, $category, 0);
        }

        $this->assertSame(['category-views: 3 rows synced'], $this->syncOutputWithBatchSize(2));
        $this->assertSame([1 => [$category => 1], 50 => [$category => 50], 51 => [$category => 51]], $this->linkViews());
    }

    #[Test]
    public function it_handles_a_batch_size_larger_than_the_highest_id(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 3);
        $this->insertArticleWithId(2, 4);
        $this->link(1, $category, 0);
        $this->link(2, $category, 0);

        $this->assertSame(['category-views: 2 rows synced'], $this->syncOutputWithBatchSize(5000));
    }

    #[Test]
    public function it_handles_a_batch_size_of_one(): void
    {
        $category = $this->insertCategory('PHP');
        foreach ([1, 2, 3] as $id) {
            $this->insertArticleWithId($id, 9);
            $this->link($id, $category, 0);
        }

        $this->assertSame(['category-views: 3 rows synced'], $this->syncOutputWithBatchSize(1));
    }

    #[Test]
    public function it_leaves_articles_updated_at_and_link_published_at_untouched(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 5);
        $this->link(1, $category, 0);
        $this->pdo()->exec("UPDATE articles SET created_at = '2020-01-01 00:00:00', updated_at = '2020-01-01 00:00:00' WHERE id = 1");

        $this->command()->run($this->input());

        $article = $this->pdo()->query('SELECT created_at, updated_at, views FROM articles WHERE id = 1')->fetch();
        $this->assertSame('2020-01-01 00:00:00', $article['updated_at']);
        $this->assertSame('2020-01-01 00:00:00', $article['created_at']);
        $this->assertSame(5, (int)$article['views']);
        $this->assertSame(
            '2024-01-02 03:04:05',
            $this->pdo()->query('SELECT published_at FROM article_category WHERE article_id = 1')->fetchColumn(),
        );
    }

    #[Test]
    public function it_lets_a_failing_sync_reach_the_runner(): void
    {
        $category = $this->insertCategory('PHP');
        $this->insertArticleWithId(1, 5);
        $this->link(1, $category, 0);
        $this->pdo()->exec('DROP TABLE article_category');

        $this->expectException(PDOException::class);

        $this->command()->run($this->input());
    }

    #[Test]
    public function it_leaves_the_claim_table_untouched(): void
    {
        $this->command()->run($this->input());

        $this->assertSame(0, $this->countRows('scheduled_commands'));
    }

    #[Test]
    public function it_leaves_the_scheduled_claim_due(): void
    {
        $this->pdo()->exec("INSERT INTO scheduled_commands (name, last_run_at) VALUES ('sync-category-views', '2024-01-02 03:04:05')");

        $this->command()->run($this->input());

        $stored = $this->pdo()->query("SELECT last_run_at FROM scheduled_commands WHERE name = 'sync-category-views'")->fetchColumn();
        $this->assertSame('2024-01-02 03:04:05', $stored);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function invalidBatchSizes(): array
    {
        return ['zero' => [0], 'negative' => [-1]];
    }

    #[Test]
    #[DataProvider('invalidBatchSizes')]
    public function it_refuses_a_batch_size_below_one(int $batchSize): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->commandWithBatchSize($batchSize);
    }

    private function command(): SyncCategoryViewsCommand
    {
        return $this->container()->get(SyncCategoryViewsCommand::class);
    }

    private function commandWithBatchSize(int $batchSize): SyncCategoryViewsCommand
    {
        $container = $this->container();
        $container->bind(SyncCategoryViewsAction::class, static fn(Container $container): SyncCategoryViewsAction => new SyncCategoryViewsAction($container->get(CategoryViewsRepository::class), $batchSize));

        return $container->get(SyncCategoryViewsCommand::class);
    }

    private function input(): Input
    {
        return new Input(SyncCategoryViewsCommand::NAME, []);
    }

    /**
     * @return string[]
     */
    private function syncOutput(): array
    {
        return $this->command()->run($this->input())->outputLines;
    }

    /**
     * @param int $batchSize
     * @return string[]
     */
    private function syncOutputWithBatchSize(int $batchSize): array
    {
        return $this->commandWithBatchSize($batchSize)->run($this->input())->outputLines;
    }

    private function insertArticleWithId(int $id, int $views): void
    {
        $this->pdo()
            ->prepare('INSERT INTO articles (id, title, announce, content, views) VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, "Article $id", 'Announce', 'Content', $views]);
    }

    private function link(int $articleId, int $categoryId, int $views): void
    {
        $this->pdo()
            ->prepare('INSERT INTO article_category (article_id, category_id, published_at, views) VALUES (?, ?, ?, ?)')
            ->execute([$articleId, $categoryId, '2024-01-02 03:04:05', $views]);
    }

    /**
     * @return array<int, array<int, int>>
     */
    private function linkViews(): array
    {
        $map = [];
        $rows = $this->pdo()->query('SELECT article_id, category_id, views FROM article_category ORDER BY article_id, category_id');
        foreach ($rows as $row) {
            $map[(int)$row['article_id']][(int)$row['category_id']] = (int)$row['views'];
        }

        return $map;
    }
}
