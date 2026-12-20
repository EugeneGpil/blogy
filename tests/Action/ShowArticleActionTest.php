<?php

declare(strict_types=1);

namespace Tests\Action;

use App\Action\ShowArticleAction;
use App\Models\ArticleQuery;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class ShowArticleActionTest extends DatabaseTestCase
{
    private ShowArticleAction $action;
    private RecordingQueryLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->log = new RecordingQueryLog();
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);
        $this->action = $container->get(ShowArticleAction::class);
    }

    #[Test]
    public function it_returns_null_and_updates_nothing_for_an_unknown_slug(): void
    {
        $id = $this->insertArticleWith('A', 'a', 'c', 5);

        $page = $this->action->run(new ArticleQuery('no-such-article', true));

        $this->assertNull($page);
        $this->assertSame(5, $this->views($id));
        $this->assertCount(1, $this->log->entries());
    }

    #[Test]
    public function it_shows_the_views_before_the_request_and_stores_one_more_for_a_reader(): void
    {
        $id = $this->categorised(10);

        $page = $this->action->run(new ArticleQuery($this->readArticleSlug($id), true));

        $this->assertNotNull($page);
        $this->assertSame(10, $page->article->views);
        $this->assertSame(11, $this->views($id));
        $this->assertCount(4, $this->log->entries());
    }

    #[Test]
    public function it_shows_n_then_n_plus_one_for_two_readers_in_a_row(): void
    {
        $id = $this->categorised(7);
        $slug = $this->readArticleSlug($id);

        $first = $this->action->run(new ArticleQuery($slug, true));
        $second = $this->action->run(new ArticleQuery($slug, true));

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame(7, $first->article->views);
        $this->assertSame(8, $second->article->views);
        $this->assertSame(9, $this->views($id));
    }

    #[Test]
    public function it_leaves_the_views_alone_when_the_request_does_not_count(): void
    {
        $id = $this->categorised(10);

        $page = $this->action->run(new ArticleQuery($this->readArticleSlug($id), false));

        $this->assertNotNull($page);
        $this->assertSame(10, $page->article->views);
        $this->assertSame(10, $this->views($id));
        $this->assertCount(3, $this->log->entries());
    }

    #[Test]
    public function it_returns_empty_categories_and_similar_for_an_uncategorised_article_and_still_counts_the_view(): void
    {
        $id = $this->insertArticleWith('Alone', 'a', 'c', 3);

        $page = $this->action->run(new ArticleQuery($this->readArticleSlug($id), true));

        $this->assertNotNull($page);
        $this->assertSame([], $page->categories);
        $this->assertSame([], $page->similar);
        $this->assertSame(4, $this->views($id));
        $this->assertCount(3, $this->log->entries(), 'find, categories, update');
    }

    #[Test]
    public function it_counts_a_view_only_for_the_requested_article(): void
    {
        $id = $this->categorised(1);
        $other = $this->categorised(100);

        $this->action->run(new ArticleQuery($this->readArticleSlug($id), true));

        $this->assertSame(2, $this->views($id));
        $this->assertSame(100, $this->views($other));
    }

    private function categorised(int $views): int
    {
        $category = $this->fetchValue('SELECT id FROM categories LIMIT 1');
        $categoryId = $category === false ? $this->insertCategory('PHP') : (int)$category;
        $id = $this->insertArticleWith('Title', 'a', 'c', $views);
        $this->linkArticle($id, $categoryId, '2024-01-01 00:00:00');

        return $id;
    }

    private function views(int $id): int
    {
        return (int)$this->fetchValue('SELECT views FROM articles WHERE id = ?', [$id]);
    }
}
