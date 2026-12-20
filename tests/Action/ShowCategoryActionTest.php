<?php

declare(strict_types=1);

namespace Tests\Action;

use App\Action\ShowCategoryAction;
use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use App\Models\ArticleCard;
use App\Models\CategoryQuery;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class ShowCategoryActionTest extends DatabaseTestCase
{
    private ShowCategoryAction $action;
    private RecordingQueryLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->log = new RecordingQueryLog();
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);
        $this->action = $container->get(ShowCategoryAction::class);
    }

    #[Test]
    public function it_returns_null_for_a_missing_category_after_one_query(): void
    {
        $page = $this->action->run(new CategoryQuery('no-such-category', ArticleSort::Date, SortDirection::Desc, 1));

        $this->assertNull($page);
        $this->assertCount(1, $this->log->entries());
    }

    #[Test]
    public function it_returns_an_empty_page_for_an_empty_category_after_two_queries(): void
    {
        $category = $this->insertCategory('Empty', 'empty');

        $page = $this->action->run(new CategoryQuery('empty', ArticleSort::Date, SortDirection::Desc, 1));

        $this->assertNotNull($page);
        $this->assertSame($category, $page->category->id);
        $this->assertSame('Empty', $page->category->name);
        $this->assertSame([], $page->articles);
        $this->assertSame(1, $page->pagination->page);
        $this->assertSame(1, $page->pagination->pages);
        $this->assertCount(2, $this->log->entries());
    }

    #[Test]
    public function it_fills_the_direction_sort_links_and_prefix_for_an_empty_category(): void
    {
        $category = $this->insertCategory('Empty', 'empty');

        $page = $this->action->run(new CategoryQuery('empty', ArticleSort::Views, SortDirection::Asc, 1));

        $this->assertNotNull($page);
        $this->assertSame(SortDirection::Asc, $page->direction);
        $this->assertCount(2, $page->sortLinks);
        $this->assertSame('/category/empty?sort=views&order=asc&page=', $page->pageUrlPrefix);
    }

    #[Test]
    public function it_fills_the_direction_sort_links_and_prefix_for_a_filled_category(): void
    {
        $category = $this->insertCategory('PHP');
        $this->seedArticles($category, 3);

        $page = $this->action->run(new CategoryQuery('php', ArticleSort::Date, SortDirection::Desc, 1));

        $this->assertNotNull($page);
        $this->assertSame(SortDirection::Desc, $page->direction);
        $this->assertSame('/category/php?sort=date&order=desc&page=', $page->pageUrlPrefix);
        $this->assertSame(['Latest', 'Most viewed'], array_map(static fn($link): string => $link->label, $page->sortLinks));
        $this->assertSame('/category/php?sort=date&order=asc', $page->sortLinks[0]->url);
        $this->assertSame('/category/php?sort=views&order=desc', $page->sortLinks[1]->url);
    }

    #[Test]
    public function it_shows_twelve_cards_on_the_first_of_three_pages_with_three_queries(): void
    {
        $category = $this->insertCategory('PHP');
        $ids = $this->seedArticles($category, 30);

        $page = $this->action->run(new CategoryQuery('php', ArticleSort::Date, SortDirection::Desc, 1));

        $this->assertNotNull($page);
        $this->assertSame(array_slice(array_reverse($ids), 0, 12), $this->articleIds($page->articles));
        $this->assertSame(1, $page->pagination->page);
        $this->assertSame(3, $page->pagination->pages);
        $this->assertSame(12, $page->pagination->perPage);
        $this->assertCount(3, $this->log->entries());
    }

    #[Test]
    public function it_shows_the_remaining_six_cards_on_the_third_page(): void
    {
        $category = $this->insertCategory('PHP');
        $ids = $this->seedArticles($category, 30);

        $page = $this->action->run(new CategoryQuery('php', ArticleSort::Date, SortDirection::Desc, 3));

        $this->assertNotNull($page);
        $this->assertSame(array_slice(array_reverse($ids), 24), $this->articleIds($page->articles));
        $this->assertSame(3, $page->pagination->page);
    }

    #[Test]
    public function it_serves_the_last_page_for_a_page_past_the_end(): void
    {
        $category = $this->insertCategory('PHP');
        $ids = $this->seedArticles($category, 30);

        $page = $this->action->run(new CategoryQuery('php', ArticleSort::Date, SortDirection::Desc, 99));

        $this->assertNotNull($page);
        $this->assertSame(3, $page->pagination->page);
        $this->assertSame(array_slice(array_reverse($ids), 24), $this->articleIds($page->articles));
    }

    #[Test]
    public function it_serves_the_last_page_for_the_largest_page_number(): void
    {
        $category = $this->insertCategory('PHP');
        $this->seedArticles($category, 13);

        $page = $this->action->run(new CategoryQuery('php', ArticleSort::Date, SortDirection::Desc, PHP_INT_MAX));

        $this->assertNotNull($page);
        $this->assertSame(2, $page->pagination->page);
        $this->assertCount(1, $page->articles);
    }

    #[Test]
    public function it_shows_exactly_twelve_articles_on_a_single_page(): void
    {
        $category = $this->insertCategory('PHP');
        $this->seedArticles($category, 12);

        $page = $this->action->run(new CategoryQuery('php', ArticleSort::Date, SortDirection::Desc, 1));

        $this->assertNotNull($page);
        $this->assertCount(12, $page->articles);
        $this->assertSame(1, $page->pagination->pages);
    }

    #[Test]
    public function it_lists_oldest_first_when_ascending(): void
    {
        $category = $this->insertCategory('PHP');
        $ids = $this->seedArticles($category, 30);

        $page = $this->action->run(new CategoryQuery('php', ArticleSort::Date, SortDirection::Asc, 1));

        $this->assertNotNull($page);
        $this->assertSame(array_slice($ids, 0, 12), $this->articleIds($page->articles));
    }

    #[Test]
    public function it_sorts_by_the_link_views(): void
    {
        $category = $this->insertCategory('PHP');
        $low = $this->insertArticle('low');
        $high = $this->insertArticle('high');
        $this->linkArticle($low, $category, '2024-01-02 00:00:00', 1);
        $this->linkArticle($high, $category, '2024-01-01 00:00:00', 9);

        $desc = $this->action->run(new CategoryQuery('php', ArticleSort::Views, SortDirection::Desc, 1));
        $asc = $this->action->run(new CategoryQuery('php', ArticleSort::Views, SortDirection::Asc, 1));

        $this->assertNotNull($desc);
        $this->assertNotNull($asc);
        $this->assertSame([$high, $low], $this->articleIds($desc->articles));
        $this->assertSame([$low, $high], $this->articleIds($asc->articles));
    }

    #[Test]
    public function it_shows_only_the_articles_of_the_requested_category(): void
    {
        $category = $this->insertCategory('PHP');
        $other = $this->insertCategory('Other');
        $mine = $this->seedArticles($category, 2);
        $this->seedArticles($other, 3);

        $page = $this->action->run(new CategoryQuery('php', ArticleSort::Date, SortDirection::Desc, 1));

        $this->assertNotNull($page);
        $this->assertSame(array_reverse($mine), $this->articleIds($page->articles));
    }

    /**
     * @return list<int> ids from the oldest to the newest
     */
    private function seedArticles(int $category, int $count): array
    {
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $ids[] = $id = $this->insertArticle(sprintf('T-%02d', $i));
            $this->linkArticle($id, $category, sprintf('2024-01-01 00:%02d:00', $i), $i);
        }

        return $ids;
    }

    /**
     * @param list<ArticleCard> $cards
     * @return list<int>
     */
    private function articleIds(array $cards): array
    {
        return array_map(static fn(ArticleCard $card): int => $card->id, $cards);
    }
}
