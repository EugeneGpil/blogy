<?php

declare(strict_types=1);

namespace Tests\Action;

use App\Action\ShowHomeAction;
use App\Models\ArticleCard;
use App\Models\CategoryLatestArticles;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class ShowHomeActionTest extends DatabaseTestCase
{
    private ShowHomeAction $action;
    private RecordingQueryLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->log = new RecordingQueryLog();
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);
        $this->action = $container->get(ShowHomeAction::class);
    }

    #[Test]
    public function it_returns_no_sections_for_an_empty_blog_with_one_query(): void
    {
        $page = $this->action->run();

        $this->assertSame([], $page->sections);
        $this->assertCount(1, $this->log->entries());
    }

    #[Test]
    public function it_shows_four_newest_articles_per_category_ordered_by_category_id_with_two_queries(): void
    {
        $first = $this->insertCategory('First');
        $second = $this->insertCategory('Second');
        $ids = [];
        foreach ([1, 2, 3, 4, 5] as $day) {
            $ids[$day] = $this->insertArticle("a$day");
            $this->linkArticle($ids[$day], $first, "2024-01-0$day 00:00:00");
        }
        $single = $this->insertArticle('single');
        $this->linkArticle($single, $second, '2024-01-01 00:00:00');

        $page = $this->action->run();

        $this->assertSame([$first, $second], $this->categoryIds($page->sections));
        $this->assertSame([$ids[5], $ids[4], $ids[3], $ids[2]], $this->articleIds($page->sections[0]));
        $this->assertSame([$single], $this->articleIds($page->sections[1]));
        $this->assertCount(2, $this->log->entries());
    }

    #[Test]
    public function it_shows_all_articles_of_a_category_with_exactly_four(): void
    {
        $category = $this->insertCategory('PHP');
        foreach ([1, 2, 3, 4] as $day) {
            $this->linkArticle($this->insertArticle("a$day"), $category, "2024-01-0$day 00:00:00");
        }

        $page = $this->action->run();

        $this->assertCount(4, $page->sections[0]->articles);
    }

    #[Test]
    public function it_shows_three_articles_of_a_category_with_three(): void
    {
        $category = $this->insertCategory('PHP');
        foreach ([1, 2, 3] as $day) {
            $this->linkArticle($this->insertArticle("a$day"), $category, "2024-01-0$day 00:00:00");
        }

        $page = $this->action->run();

        $this->assertCount(3, $page->sections[0]->articles);
    }

    #[Test]
    public function it_skips_a_category_without_links(): void
    {
        $this->insertCategory('Empty');
        $filled = $this->insertCategory('Filled');
        $this->linkArticle($this->insertArticle(), $filled, '2024-01-01 00:00:00');

        $page = $this->action->run();

        $this->assertSame([$filled], $this->categoryIds($page->sections));
    }

    #[Test]
    public function it_lists_a_category_with_several_links_once(): void
    {
        $category = $this->insertCategory('PHP');
        $this->linkArticle($this->insertArticle('a'), $category, '2024-01-01 00:00:00');
        $this->linkArticle($this->insertArticle('b'), $category, '2024-01-02 00:00:00');

        $page = $this->action->run();

        $this->assertCount(1, $page->sections);
        $this->assertCount(2, $page->sections[0]->articles);
    }

    #[Test]
    public function it_puts_the_higher_article_id_first_on_equal_dates(): void
    {
        $category = $this->insertCategory('PHP');
        $low = $this->insertArticle('low');
        $high = $this->insertArticle('high');
        $this->linkArticle($low, $category, '2024-01-01 00:00:00');
        $this->linkArticle($high, $category, '2024-01-01 00:00:00');

        $page = $this->action->run();

        $this->assertSame([$high, $low], $this->articleIds($page->sections[0]));
    }

    #[Test]
    public function it_shows_an_article_of_two_categories_in_both(): void
    {
        $first = $this->insertCategory('First');
        $second = $this->insertCategory('Second');
        $shared = $this->insertArticle('shared');
        $this->linkArticle($shared, $first, '2024-01-01 00:00:00');
        $this->linkArticle($shared, $second, '2024-01-01 00:00:00');

        $page = $this->action->run();

        $this->assertSame([$shared], $this->articleIds($page->sections[0]));
        $this->assertSame([$shared], $this->articleIds($page->sections[1]));
    }

    #[Test]
    public function it_keeps_an_article_without_images(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticle('bare');
        $this->linkArticle($id, $category, '2024-01-01 00:00:00');

        $page = $this->action->run();

        $card = $page->sections[0]->articles[0];
        $this->assertSame($id, $card->id);
        $this->assertNull($card->images->mobileFallback);
    }

    #[Test]
    public function it_shows_only_the_first_twenty_categories(): void
    {
        $categoryIds = [];
        for ($i = 1; $i <= 21; $i++) {
            $categoryIds[] = $this->insertCategory("Category $i");
            $this->linkArticle($this->insertArticle("a$i"), $categoryIds[$i - 1], '2024-01-01 00:00:00');
        }

        $page = $this->action->run();

        $this->assertSame(array_slice($categoryIds, 0, 20), $this->categoryIds($page->sections));
        $this->assertCount(2, $this->log->entries());
    }

    /**
     * @param list<CategoryLatestArticles> $sections
     * @return list<int>
     */
    private function categoryIds(array $sections): array
    {
        return array_map(static fn(CategoryLatestArticles $section): int => $section->category->id, $sections);
    }

    /**
     * @param CategoryLatestArticles $section
     * @return list<int>
     */
    private function articleIds(CategoryLatestArticles $section): array
    {
        return array_map(static fn(ArticleCard $card): int => $card->id, $section->articles);
    }
}
