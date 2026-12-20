<?php

declare(strict_types=1);

namespace Tests\Task;

use App\Models\ArticleCard;
use App\Models\Category;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use App\Task\ArticlePageTask;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class ArticlePageTaskTest extends DatabaseTestCase
{
    private RecordingQueryLog $log;
    private ArticlePageTask $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->log = new RecordingQueryLog();
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);
        $this->task = $container->get(ArticlePageTask::class);
    }

    #[Test]
    public function it_returns_null_for_an_unknown_slug_after_one_query(): void
    {
        $this->insertArticle('Known');

        $page = $this->task->run('no-such-article');

        $this->assertNull($page);
        $this->assertCount(1, $this->log->entries());
    }

    #[Test]
    public function it_returns_the_article_fields(): void
    {
        $id = $this->insertArticleWith('Golden River', 'The announce', "First\n\nSecond", 17);
        $slug = $this->readArticleSlug($id);

        $page = $this->task->run($slug);

        $this->assertNotNull($page);
        $this->assertSame($id, $page->article->id);
        $this->assertSame($slug, $page->article->slug);
        $this->assertSame('Golden River', $page->article->title);
        $this->assertSame('The announce', $page->article->announce);
        $this->assertSame("First\n\nSecond", $page->article->content);
        $this->assertSame(17, $page->article->views);
    }

    #[Test]
    public function it_orders_the_categories_by_name(): void
    {
        $zeta = $this->insertCategory('Zeta');
        $alpha = $this->insertCategory('Alpha');
        $mid = $this->insertCategory('Mid');
        $id = $this->insertArticle('A');
        foreach ([$zeta, $alpha, $mid] as $category) {
            $this->linkArticle($id, $category, '2024-01-01 00:00:00');
        }

        $page = $this->task->run($this->readArticleSlug($id));

        $this->assertNotNull($page);
        $this->assertSame(['Alpha', 'Mid', 'Zeta'], array_map(static fn(Category $c): string => $c->name, $page->categories));
        $this->assertSame([$alpha, $mid, $zeta], array_map(static fn(Category $c): int => $c->id, $page->categories));
    }

    #[Test]
    public function it_ranks_similar_articles_by_shared_categories_then_date_then_id(): void
    {
        $one = $this->insertCategory('One');
        $two = $this->insertCategory('Two');
        $three = $this->insertCategory('Three');
        $subject = $this->insertArticle('Subject');
        $this->linkAll($subject, [$one, $two, $three], '2024-01-01 00:00:00');
        $sharesThree = $this->insertArticle('Shares three');
        $this->linkAll($sharesThree, [$one, $two, $three], '2020-01-01 00:00:00');
        $sharesTwoNew = $this->insertArticle('Shares two new');
        $this->linkAll($sharesTwoNew, [$one, $two], '2024-06-01 00:00:00');
        $sharesTwoOld = $this->insertArticle('Shares two old');
        $this->linkAll($sharesTwoOld, [$one, $two], '2023-06-01 00:00:00');
        $sharesOne = $this->insertArticle('Shares one');
        $this->linkAll($sharesOne, [$three], '2025-01-01 00:00:00');

        $page = $this->task->run($this->readArticleSlug($subject));

        $this->assertNotNull($page);
        $this->assertSame([$sharesThree, $sharesTwoNew, $sharesTwoOld], $this->ids($page->similar));
    }

    #[Test]
    public function it_breaks_a_date_tie_by_the_higher_id(): void
    {
        $category = $this->insertCategory('One');
        $subject = $this->insertArticle('Subject');
        $this->linkAll($subject, [$category], '2024-01-01 00:00:00');
        $older = $this->insertArticle('Lower id');
        $this->linkAll($older, [$category], '2024-03-01 00:00:00');
        $newer = $this->insertArticle('Higher id');
        $this->linkAll($newer, [$category], '2024-03-01 00:00:00');

        $page = $this->task->run($this->readArticleSlug($subject));

        $this->assertNotNull($page);
        $this->assertSame([$newer, $older], $this->ids($page->similar));
    }

    #[Test]
    public function it_returns_at_most_three_similar_articles_and_never_the_article_itself(): void
    {
        $category = $this->insertCategory('One');
        $subject = $this->insertArticle('Subject');
        $this->linkAll($subject, [$category], '2030-01-01 00:00:00');
        for ($i = 1; $i <= 5; $i++) {
            $this->linkAll($this->insertArticle("S$i"), [$category], "2024-01-0$i 00:00:00");
        }

        $page = $this->task->run($this->readArticleSlug($subject));

        $this->assertNotNull($page);
        $this->assertCount(3, $page->similar);
        $this->assertNotContains($subject, $this->ids($page->similar));
    }

    #[Test]
    public function it_returns_what_exists_when_fewer_than_three_are_similar(): void
    {
        $category = $this->insertCategory('One');
        $other = $this->insertCategory('Other');
        $subject = $this->insertArticle('Subject');
        $this->linkAll($subject, [$category], '2024-01-01 00:00:00');
        $match = $this->insertArticle('Match');
        $this->linkAll($match, [$category], '2024-01-02 00:00:00');
        $this->linkAll($this->insertArticle('Unrelated'), [$other], '2024-01-03 00:00:00');

        $page = $this->task->run($this->readArticleSlug($subject));

        $this->assertNotNull($page);
        $this->assertSame([$match], $this->ids($page->similar));
    }

    #[Test]
    public function it_returns_no_similar_articles_when_nobody_shares_a_category(): void
    {
        $category = $this->insertCategory('One');
        $subject = $this->insertArticle('Subject');
        $this->linkAll($subject, [$category], '2024-01-01 00:00:00');
        $this->insertArticle('Uncategorised');

        $page = $this->task->run($this->readArticleSlug($subject));

        $this->assertNotNull($page);
        $this->assertSame([], $page->similar);
    }

    #[Test]
    public function it_returns_empty_categories_and_similar_without_a_similar_query_for_an_uncategorised_article(): void
    {
        $other = $this->insertCategory('Other');
        $this->linkAll($this->insertArticle('Linked'), [$other], '2024-01-01 00:00:00');
        $id = $this->insertArticle('Alone');

        $page = $this->task->run($this->readArticleSlug($id));

        $this->assertNotNull($page);
        $this->assertSame([], $page->categories);
        $this->assertSame([], $page->similar);
        $this->assertCount(2, $this->log->entries(), 'find and categories only');
    }

    #[Test]
    public function it_lists_all_categories_but_finds_similar_articles_through_the_first_ten_by_name(): void
    {
        $subject = $this->insertArticle('Subject');
        $categories = [];
        for ($i = 1; $i <= 12; $i++) {
            $categories[$i] = $this->insertCategory(sprintf('Cat %02d', $i));
            $this->linkAll($subject, [$categories[$i]], '2024-01-01 00:00:00');
        }
        $viaTenth = $this->insertArticle('Via tenth');
        $this->linkAll($viaTenth, [$categories[10]], '2024-02-01 00:00:00');
        $viaEleventh = $this->insertArticle('Via eleventh');
        $this->linkAll($viaEleventh, [$categories[11]], '2024-03-01 00:00:00');
        $viaTwelfth = $this->insertArticle('Via twelfth');
        $this->linkAll($viaTwelfth, [$categories[12]], '2024-04-01 00:00:00');

        $page = $this->task->run($this->readArticleSlug($subject));

        $this->assertNotNull($page);
        $this->assertCount(12, $page->categories);
        $this->assertSame([$viaTenth], $this->ids($page->similar));
    }

    #[Test]
    public function it_runs_three_queries_for_a_categorised_article(): void
    {
        $category = $this->insertCategory('One');
        $id = $this->insertArticle('A');
        $this->linkAll($id, [$category], '2024-01-01 00:00:00');

        $this->task->run($this->readArticleSlug($id));

        $this->assertCount(3, $this->log->entries());
    }

    #[Test]
    public function it_does_not_touch_the_views(): void
    {
        $category = $this->insertCategory('One');
        $id = $this->insertArticleWith('A', 'a', 'c', 41);
        $this->linkAll($id, [$category], '2024-01-01 00:00:00');

        $this->task->run($this->readArticleSlug($id));

        $this->assertSame(41, (int)$this->fetchValue('SELECT views FROM articles WHERE id = ?', [$id]));
    }

    /**
     * @param int $article
     * @param list<int> $categories
     * @param string $publishedAt
     */
    private function linkAll(int $article, array $categories, string $publishedAt): void
    {
        foreach ($categories as $category) {
            $this->linkArticle($article, $category, $publishedAt);
        }
    }

    /**
     * @param list<ArticleCard> $cards
     * @return list<int>
     */
    private function ids(array $cards): array
    {
        return array_map(static fn(ArticleCard $card): int => $card->id, $cards);
    }
}
