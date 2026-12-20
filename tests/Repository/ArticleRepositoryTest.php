<?php

declare(strict_types=1);

namespace Tests\Repository;

use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use App\Models\ArticleCard;
use App\Models\Category;
use App\Models\CategoryLatestArticles;
use App\Models\ImageFile;
use App\Repository\ArticleRepository;
use App\Repository\CategoryRepository;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use App\Ship\Http\NotFoundException;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class ArticleRepositoryTest extends DatabaseTestCase
{
    private const int CATEGORY_LIMIT = 20;

    private ArticleRepository $repository;
    private RecordingQueryLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->log = new RecordingQueryLog();
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);
        $this->repository = $container->get(ArticleRepository::class);
    }

    #[Test]
    public function it_increments_views_of_an_existing_article(): void
    {
        $id = $this->insertArticleWith('A', 'a', 'c', 5);

        $this->assertSame(1, $this->repository->incrementViews($id));
        $this->assertSame(6, $this->storedViews($id));
    }

    #[Test]
    public function it_adds_two_views_for_two_increments(): void
    {
        $id = $this->insertArticleWith('A', 'a', 'c', 0);

        $this->repository->incrementViews($id);
        $this->repository->incrementViews($id);

        $this->assertSame(2, $this->storedViews($id));
    }

    #[Test]
    public function it_affects_no_row_when_incrementing_a_missing_article(): void
    {
        $this->assertSame(0, $this->repository->incrementViews(9999));
        $this->assertSame(0, $this->countRows('articles'));
    }

    #[Test]
    public function it_finds_an_article_with_all_fields(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticleWith('Title X', 'Announce X', 'Content X', 42);
        $this->linkArticle($id, $category, '2024-03-04 05:06:07');
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/d.webp', 800, 500);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 801, 501);
        $this->insertArticleImage($id, 'mobile.modern', '/uploads/m.webp', 400, 250);
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 401, 251);

        $detail = $this->repository->findBySlugOrFail($this->readArticleSlug($id));

        $this->assertSame($id, $detail->id);
        $this->assertSame('Title X', $detail->title);
        $this->assertSame('Announce X', $detail->announce);
        $this->assertSame('Content X', $detail->content);
        $this->assertSame(42, $detail->views);
        $this->assertEquals(new DateTimeImmutable('2024-03-04 05:06:07'), $detail->publishedAt);
        $this->assertEquals(new ImageFile('/uploads/d.webp', 800, 500), $detail->images->desktopModern);
        $this->assertEquals(new ImageFile('/uploads/d.jpg', 801, 501), $detail->images->desktopFallback);
        $this->assertEquals(new ImageFile('/uploads/m.webp', 400, 250), $detail->images->mobileModern);
        $this->assertEquals(new ImageFile('/uploads/m.jpg', 401, 251), $detail->images->mobileFallback);
    }

    #[Test]
    public function it_throws_not_found_for_a_missing_article_after_one_query(): void
    {
        try {
            $this->repository->findBySlugOrFail('missing');
            $this->fail('NotFoundException expected');
        } catch (NotFoundException) {
            $this->assertCount(1, $this->log->entries());
        }
    }

    #[Test]
    public function it_has_no_date_for_an_article_without_links(): void
    {
        $id = $this->insertArticle();

        $detail = $this->repository->findBySlugOrFail($this->readArticleSlug($id));

        $this->assertNull($detail->publishedAt);
    }

    #[Test]
    public function it_uses_the_shared_date_of_an_article_linked_to_two_categories(): void
    {
        $first = $this->insertCategory('A');
        $second = $this->insertCategory('B');
        $id = $this->insertArticle();
        $this->linkArticle($id, $first, '2024-03-04 05:06:07');
        $this->linkArticle($id, $second, '2024-03-04 05:06:07');

        $detail = $this->repository->findBySlugOrFail($this->readArticleSlug($id));

        $this->assertEquals(new DateTimeImmutable('2024-03-04 05:06:07'), $detail->publishedAt);
    }

    #[Test]
    public function it_returns_null_images_when_the_image_rows_are_missing(): void
    {
        $id = $this->insertArticle();

        $detail = $this->repository->findBySlugOrFail($this->readArticleSlug($id));

        $this->assertNull($detail->images->desktopModern);
        $this->assertNull($detail->images->desktopFallback);
        $this->assertNull($detail->images->mobileModern);
        $this->assertNull($detail->images->mobileFallback);
    }

    #[Test]
    public function it_returns_only_the_images_that_exist(): void
    {
        $id = $this->insertArticle();
        $this->insertArticleImage($id, 'mobile.modern', '/uploads/m.webp', 400, 250);

        $detail = $this->repository->findBySlugOrFail($this->readArticleSlug($id));

        $this->assertEquals(new ImageFile('/uploads/m.webp', 400, 250), $detail->images->mobileModern);
        $this->assertNull($detail->images->desktopModern);
        $this->assertNull($detail->images->desktopFallback);
        $this->assertNull($detail->images->mobileFallback);
    }

    #[Test]
    public function it_ignores_images_of_other_articles_and_of_categories(): void
    {
        $id = $this->insertArticle();
        $other = $this->insertArticle();
        $this->insertArticleImage($other, 'desktop.modern', '/uploads/other.webp', 1, 1);
        $this->runQuery("INSERT INTO images (model_type, model_id, variant, path, width, height) VALUES ('category', ?, 'desktop.modern', '/uploads/c.webp', 1, 1)", [$id]);

        $detail = $this->repository->findBySlugOrFail($this->readArticleSlug($id));

        $this->assertNull($detail->images->desktopModern);
    }

    #[Test]
    public function it_returns_long_content_whole(): void
    {
        $content = str_repeat('0123456789', 8000);
        $id = $this->insertArticleWith('Long', 'a', $content, 0);

        $detail = $this->repository->findBySlugOrFail($this->readArticleSlug($id));

        $this->assertSame(80000, strlen($detail->content));
        $this->assertSame($content, $detail->content);
    }

    #[Test]
    public function it_does_not_change_views_when_finding_an_article(): void
    {
        $id = $this->insertArticleWith('A', 'a', 'c', 7);

        $detail = $this->repository->findBySlugOrFail($this->readArticleSlug($id));

        $this->assertSame(7, $detail->views);
        $this->assertSame(7, $this->storedViews($id));
    }

    #[Test]
    public function it_counts_the_links_of_a_category(): void
    {
        $category = $this->insertCategory('PHP');
        $other = $this->insertCategory('Other');
        for ($i = 0; $i < 4; $i++) {
            $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');
        }
        $this->linkArticle($this->insertArticle(), $other, '2024-01-01 00:00:00');

        $this->assertSame(4, $this->repository->countByCategory($category));
    }

    #[Test]
    public function it_counts_zero_for_an_empty_or_missing_category(): void
    {
        $empty = $this->insertCategory('Empty');

        $this->assertSame(0, $this->repository->countByCategory($empty));
        $this->assertSame(0, $this->repository->countByCategory(9999));
    }

    #[Test]
    public function it_pages_a_category_newest_first_with_ties_by_higher_id(): void
    {
        $category = $this->insertCategory('PHP');
        $old = $this->insertArticle('old');
        $tieLow = $this->insertArticle('tie-low');
        $tieHigh = $this->insertArticle('tie-high');
        $new = $this->insertArticle('new');
        $this->linkArticle($old, $category, '2024-01-01 00:00:00');
        $this->linkArticle($tieLow, $category, '2024-02-01 00:00:00');
        $this->linkArticle($tieHigh, $category, '2024-02-01 00:00:00');
        $this->linkArticle($new, $category, '2024-03-01 00:00:00');

        $cards = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 10, 0);

        $this->assertSame([$new, $tieHigh, $tieLow, $old], $this->ids($cards));
    }

    #[Test]
    public function it_sorts_by_the_link_views_not_the_article_views(): void
    {
        $category = $this->insertCategory('PHP');
        $low = $this->insertArticleWith('low', 'a', 'c', 1000);
        $high = $this->insertArticleWith('high', 'a', 'c', 1);
        $tieLow = $this->insertArticleWith('tie-low', 'a', 'c', 0);
        $tieHigh = $this->insertArticleWith('tie-high', 'a', 'c', 0);
        $this->linkArticle($low, $category, '2024-01-01 00:00:00', 5);
        $this->linkArticle($high, $category, '2024-01-01 00:00:00', 50);
        $this->linkArticle($tieLow, $category, '2024-01-01 00:00:00', 20);
        $this->linkArticle($tieHigh, $category, '2024-01-01 00:00:00', 20);

        $cards = $this->repository->findPageByCategory($category, ArticleSort::Views, SortDirection::Desc, 10, 0);

        $this->assertSame([$high, $tieHigh, $tieLow, $low], $this->ids($cards));
    }

    #[Test]
    public function it_pages_with_limit_and_offset(): void
    {
        $category = $this->insertCategory('PHP');
        $expected = [];
        for ($i = 1; $i <= 12; $i++) {
            $id = $this->insertArticle("A$i");
            $this->linkArticle($id, $category, sprintf('2024-01-%02d 00:00:00', $i));
            $expected[] = $id;
        }
        $newestFirst = array_reverse($expected);

        $first = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 9, 0);
        $second = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 9, 9);
        $past = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 9, 18);

        $this->assertSame(array_slice($newestFirst, 0, 9), $this->ids($first));
        $this->assertSame(array_slice($newestFirst, 9), $this->ids($second));
        $this->assertCount(3, $second);
        $this->assertSame([], $past);
    }

    #[Test]
    public function it_returns_an_empty_page_for_an_empty_category(): void
    {
        $category = $this->insertCategory('Empty');

        $this->assertSame([], $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 9, 0));
        $this->assertSame([], $this->repository->findPageByCategory($category, ArticleSort::Views, SortDirection::Desc, 9, 0));
    }

    #[Test]
    public function it_excludes_articles_of_other_categories_from_a_page(): void
    {
        $category = $this->insertCategory('PHP');
        $other = $this->insertCategory('Other');
        $mine = $this->insertArticle();
        $theirs = $this->insertArticle();
        $this->linkArticle($mine, $category, '2024-01-01 00:00:00');
        $this->linkArticle($theirs, $other, '2024-02-01 00:00:00');

        $cards = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 10, 0);

        $this->assertSame([$mine], $this->ids($cards));
    }

    #[Test]
    public function it_returns_cards_without_images_as_null_variants(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticle();
        $this->linkArticle($id, $category, '2024-01-01 00:00:00');

        $cards = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 10, 0);

        $this->assertCount(1, $cards);
        $this->assertNull($cards[0]->images->desktopModern);
        $this->assertNull($cards[0]->images->desktopFallback);
        $this->assertNull($cards[0]->images->mobileModern);
        $this->assertNull($cards[0]->images->mobileFallback);
    }

    #[Test]
    public function it_fills_a_card_with_fields_images_and_the_link_date(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticleWith('Card title', 'Card announce', 'c', 0);
        $this->linkArticle($id, $category, '2024-05-06 07:08:09');
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/d.webp', 800, 500);
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 400, 250);

        $cards = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 10, 0);

        $this->assertCount(1, $cards);
        $this->assertSame($id, $cards[0]->id);
        $this->assertSame('Card title', $cards[0]->title);
        $this->assertSame('Card announce', $cards[0]->announce);
        $this->assertEquals(new DateTimeImmutable('2024-05-06 07:08:09'), $cards[0]->publishedAt);
        $this->assertEquals(new ImageFile('/uploads/d.webp', 800, 500), $cards[0]->images->desktopModern);
        $this->assertNull($cards[0]->images->desktopFallback);
        $this->assertNull($cards[0]->images->mobileModern);
        $this->assertEquals(new ImageFile('/uploads/m.jpg', 400, 250), $cards[0]->images->mobileFallback);
    }

    #[Test]
    public function it_ranks_similar_articles_by_shared_categories_then_date_then_id(): void
    {
        $c1 = $this->insertCategory('C1');
        $c2 = $this->insertCategory('C2');
        $c3 = $this->insertCategory('C3');
        $source = $this->insertArticle('source');
        $oneOld = $this->insertArticle('one-old');
        $oneNewLow = $this->insertArticle('one-new-low');
        $oneNewHigh = $this->insertArticle('one-new-high');
        $two = $this->insertArticle('two');
        $this->linkArticle($source, $c1, '2024-01-01 00:00:00');
        $this->linkArticle($source, $c2, '2024-01-01 00:00:00');
        $this->linkArticle($oneOld, $c1, '2024-01-10 00:00:00');
        $this->linkArticle($oneNewLow, $c2, '2024-02-10 00:00:00');
        $this->linkArticle($oneNewHigh, $c1, '2024-02-10 00:00:00');
        $this->linkArticle($two, $c1, '2023-01-01 00:00:00');
        $this->linkArticle($two, $c2, '2023-01-01 00:00:00');
        $this->linkArticle($this->insertArticle('unrelated'), $c3, '2025-01-01 00:00:00');

        $cards = $this->repository->findSimilar($source, $this->categoriesOf($source), 10);

        $this->assertSame([$two, $oneNewHigh, $oneNewLow, $oneOld], $this->ids($cards));
    }

    #[Test]
    public function it_ranks_similar_articles_of_a_many_category_source_with_ties_and_a_limit(): void
    {
        $categories = [];
        for ($i = 1; $i <= 5; $i++) {
            $categories[$i] = $this->insertCategory("C$i");
        }
        $source = $this->insertArticle('source');
        foreach ($categories as $category) {
            $this->linkArticle($source, $category, '2024-01-01 00:00:00');
        }
        $three = $this->insertArticle('three');
        $twoOld = $this->insertArticle('two-old');
        $twoNew = $this->insertArticle('two-new');
        $five = $this->insertArticle('five');
        foreach ([1, 2, 3] as $i) {
            $this->linkArticle($three, $categories[$i], '2020-01-01 00:00:00');
        }
        foreach ([1, 2] as $i) {
            $this->linkArticle($twoOld, $categories[$i], '2021-01-01 00:00:00');
            $this->linkArticle($twoNew, $categories[$i], '2023-01-01 00:00:00');
        }
        foreach ($categories as $category) {
            $this->linkArticle($five, $category, '2019-01-01 00:00:00');
        }

        $this->assertSame([$five, $three, $twoNew], $this->ids($this->repository->findSimilar($source, $this->categoriesOf($source), 3)));
        $this->assertSame([$five, $three, $twoNew, $twoOld], $this->ids($this->repository->findSimilar($source, $this->categoriesOf($source), 10)));
    }

    #[Test]
    public function it_finds_similar_articles_through_the_one_category_that_overlaps(): void
    {
        $shared = $this->insertCategory('Shared');
        $lonely = $this->insertCategory('Lonely');
        $source = $this->insertArticle('source');
        $other = $this->insertArticle('other');
        $this->linkArticle($source, $shared, '2024-01-01 00:00:00');
        $this->linkArticle($source, $lonely, '2024-01-01 00:00:00');
        $this->linkArticle($other, $shared, '2024-01-02 00:00:00');

        $this->assertSame([$other], $this->ids($this->repository->findSimilar($source, $this->categoriesOf($source), 3)));
    }

    #[Test]
    public function it_carries_the_article_slug_on_page_and_latest_cards(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticle('slugged');
        $this->linkArticle($id, $category, '2024-01-01 00:00:00');
        $slug = $this->readArticleSlug($id);

        $page = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 10, 0);
        $latest = $this->findLatestPerCategory(3);

        $this->assertSame($slug, $page[0]->slug);
        $this->assertSame($slug, $latest[0]->articles[0]->slug);
    }

    #[Test]
    public function it_excludes_the_source_and_lists_a_double_match_once(): void
    {
        $c1 = $this->insertCategory('C1');
        $c2 = $this->insertCategory('C2');
        $source = $this->insertArticle();
        $twin = $this->insertArticle();
        $this->linkArticle($source, $c1, '2024-01-01 00:00:00');
        $this->linkArticle($source, $c2, '2024-01-01 00:00:00');
        $this->linkArticle($twin, $c1, '2024-01-02 00:00:00');
        $this->linkArticle($twin, $c2, '2024-01-02 00:00:00');

        $cards = $this->repository->findSimilar($source, $this->categoriesOf($source), 10);

        $this->assertSame([$twin], $this->ids($cards));
    }

    #[Test]
    public function it_limits_the_similar_articles(): void
    {
        $category = $this->insertCategory('C');
        $source = $this->insertArticle();
        $this->linkArticle($source, $category, '2024-01-01 00:00:00');
        for ($i = 1; $i <= 5; $i++) {
            $this->linkArticle($this->insertArticle("S$i"), $category, sprintf('2024-02-%02d 00:00:00', $i));
        }

        $this->assertCount(3, $this->repository->findSimilar($source, $this->categoriesOf($source), 3));
    }

    #[Test]
    public function it_finds_no_similar_articles_without_shared_categories(): void
    {
        $c1 = $this->insertCategory('C1');
        $c2 = $this->insertCategory('C2');
        $source = $this->insertArticle();
        $other = $this->insertArticle();
        $this->linkArticle($source, $c1, '2024-01-01 00:00:00');
        $this->linkArticle($other, $c2, '2024-01-01 00:00:00');

        $this->assertSame([], $this->repository->findSimilar($source, $this->categoriesOf($source), 10));
    }

    #[Test]
    public function it_finds_no_similar_articles_for_an_article_without_links(): void
    {
        $category = $this->insertCategory('C');
        $source = $this->insertArticle();
        $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');

        $this->assertSame([], $this->repository->findSimilar($source, $this->categoriesOf($source), 10));
    }

    #[Test]
    public function it_fills_similar_cards_with_fields_and_images(): void
    {
        $category = $this->insertCategory('C');
        $source = $this->insertArticle();
        $similar = $this->insertArticleWith('Similar', 'Similar announce', 'c', 0);
        $this->linkArticle($source, $category, '2024-01-01 00:00:00');
        $this->linkArticle($similar, $category, '2024-04-05 06:07:08');
        $this->insertArticleImage($similar, 'desktop.fallback', '/uploads/d.jpg', 800, 500);

        $cards = $this->repository->findSimilar($source, $this->categoriesOf($source), 5);

        $this->assertCount(1, $cards);
        $this->assertSame('Similar', $cards[0]->title);
        $this->assertSame('Similar announce', $cards[0]->announce);
        $this->assertEquals(new DateTimeImmutable('2024-04-05 06:07:08'), $cards[0]->publishedAt);
        $this->assertEquals(new ImageFile('/uploads/d.jpg', 800, 500), $cards[0]->images->desktopFallback);
        $this->assertNull($cards[0]->images->desktopModern);
    }

    #[Test]
    public function it_groups_the_latest_articles_per_category_ordered_by_category_id(): void
    {
        $first = $this->insertCategory('First');
        $second = $this->insertCategory('Second');
        $a1 = $this->insertArticle('a1');
        $a2 = $this->insertArticle('a2');
        $a3 = $this->insertArticle('a3');
        $a4 = $this->insertArticle('a4');
        $b1 = $this->insertArticle('b1');
        $this->linkArticle($a1, $first, '2024-01-01 00:00:00');
        $this->linkArticle($a2, $first, '2024-01-02 00:00:00');
        $this->linkArticle($a3, $first, '2024-01-03 00:00:00');
        $this->linkArticle($a4, $first, '2024-01-04 00:00:00');
        $this->linkArticle($b1, $second, '2024-01-01 00:00:00');

        $groups = $this->findLatestPerCategory(3);

        $this->assertCount(2, $groups);
        $this->assertSame($first, $groups[0]->category->id);
        $this->assertSame([$a4, $a3, $a2], $this->ids($groups[0]->articles));
        $this->assertSame($second, $groups[1]->category->id);
        $this->assertSame([$b1], $this->ids($groups[1]->articles));
    }

    #[Test]
    public function it_breaks_latest_ties_by_higher_id(): void
    {
        $category = $this->insertCategory('C');
        $low = $this->insertArticle();
        $high = $this->insertArticle();
        $this->linkArticle($low, $category, '2024-01-01 00:00:00');
        $this->linkArticle($high, $category, '2024-01-01 00:00:00');

        $groups = $this->findLatestPerCategory(1);

        $this->assertSame([$high], $this->ids($groups[0]->articles));
    }

    #[Test]
    public function it_shows_an_article_of_two_categories_in_both_groups(): void
    {
        $first = $this->insertCategory('First');
        $second = $this->insertCategory('Second');
        $shared = $this->insertArticle();
        $this->linkArticle($shared, $first, '2024-01-01 00:00:00');
        $this->linkArticle($shared, $second, '2024-01-01 00:00:00');

        $groups = $this->findLatestPerCategory(3);

        $this->assertCount(2, $groups);
        $this->assertSame([$shared], $this->ids($groups[0]->articles));
        $this->assertSame([$shared], $this->ids($groups[1]->articles));
    }

    #[Test]
    public function it_omits_empty_categories_from_the_latest_groups(): void
    {
        $this->insertCategory('Empty');
        $filled = $this->insertCategory('Filled');
        $this->linkArticle($this->insertArticle(), $filled, '2024-01-01 00:00:00');

        $groups = $this->findLatestPerCategory(3);

        $this->assertCount(1, $groups);
        $this->assertSame($filled, $groups[0]->category->id);
    }

    #[Test]
    public function it_returns_no_latest_groups_without_data(): void
    {
        $this->assertSame([], $this->findLatestPerCategory(3));
    }

    #[Test]
    public function it_returns_no_latest_groups_for_an_empty_category_and_an_unlinked_article(): void
    {
        $this->insertCategory('Empty');
        $this->insertArticle();

        $this->assertSame([], $this->findLatestPerCategory(3));
    }

    #[Test]
    public function it_fills_the_group_category_completely(): void
    {
        $category = $this->insertCategory('PHP', 'php-slug');
        $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');

        $groups = $this->findLatestPerCategory(3);

        $this->assertInstanceOf(CategoryLatestArticles::class, $groups[0]);
        $this->assertSame($category, $groups[0]->category->id);
        $this->assertSame('PHP', $groups[0]->category->name);
        $this->assertSame('php-slug', $groups[0]->category->slug);
        $this->assertSame('About PHP', $groups[0]->category->description);
    }

    #[Test]
    public function it_fills_latest_cards_with_images_and_the_link_date(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticleWith('T', 'Ann', 'c', 0);
        $this->linkArticle($id, $category, '2024-06-07 08:09:10');
        $this->insertArticleImage($id, 'mobile.modern', '/uploads/m.webp', 400, 250);

        $groups = $this->findLatestPerCategory(3);

        $card = $groups[0]->articles[0];
        $this->assertSame('T', $card->title);
        $this->assertSame('Ann', $card->announce);
        $this->assertEquals(new DateTimeImmutable('2024-06-07 08:09:10'), $card->publishedAt);
        $this->assertEquals(new ImageFile('/uploads/m.webp', 400, 250), $card->images->mobileModern);
        $this->assertNull($card->images->desktopModern);
    }

    #[Test]
    public function it_issues_exactly_one_statement_per_method(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticle();
        $other = $this->insertArticle();
        $this->linkArticle($id, $category, '2024-01-01 00:00:00');
        $this->linkArticle($other, $category, '2024-01-02 00:00:00');

        $categories = $this->container()->get(CategoryRepository::class)->findWithArticles(self::CATEGORY_LIMIT);
        $own = $this->categoriesOf($id);
        $calls = [
            fn() => $this->repository->incrementViews($id),
            fn() => $this->repository->findBySlugOrFail($this->readArticleSlug($id)),
            fn() => $this->repository->countByCategory($category),
            fn() => $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 9, 0),
            fn() => $this->repository->findPageByCategory($category, ArticleSort::Views, SortDirection::Desc, 9, 0),
            fn() => $this->repository->findSimilar($id, $own, 3),
            fn() => $this->repository->findLatestByCategories($categories, 3),
        ];

        foreach ($calls as $position => $call) {
            $before = count($this->log->entries());
            $call();
            $this->assertSame($before + 1, count($this->log->entries()), "call #$position must issue exactly one statement");
        }
    }

    #[Test]
    public function it_pages_the_views_sort_without_gaps_or_repeats_across_tied_page_boundaries(): void
    {
        $category = $this->insertCategory('PHP');
        $viewsByArticle = [];
        foreach ([30, 20, 20, 20, 20, 20, 10] as $index => $views) {
            $id = $this->insertArticle("A$index");
            $this->linkArticle($id, $category, '2024-01-01 00:00:00', $views);
            $viewsByArticle[$id] = $views;
        }
        $ids = array_keys($viewsByArticle);
        usort($ids, static fn(int $a, int $b): int => [$viewsByArticle[$b], $b] <=> [$viewsByArticle[$a], $a]);

        $paged = [];
        foreach ([0, 2, 4, 6] as $offset) {
            $paged = array_merge($paged, $this->ids($this->repository->findPageByCategory($category, ArticleSort::Views, SortDirection::Desc, 2, $offset)));
        }

        $this->assertSame($ids, $paged);
    }

    #[Test]
    public function it_pages_the_date_sort_without_gaps_or_repeats_across_tied_page_boundaries(): void
    {
        $category = $this->insertCategory('PHP');
        $expected = [];
        foreach (['2024-03-01', '2024-02-01', '2024-02-01', '2024-02-01', '2024-02-01', '2024-01-01'] as $index => $date) {
            $id = $this->insertArticle("A$index");
            $this->linkArticle($id, $category, "$date 00:00:00");
            $expected[] = [$date, $id];
        }
        usort($expected, static fn(array $a, array $b): int => [$b[0], $b[1]] <=> [$a[0], $a[1]]);

        $paged = [];
        foreach ([0, 4] as $offset) {
            $paged = array_merge($paged, $this->ids($this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 4, $offset)));
        }

        $this->assertSame(array_column($expected, 1), $paged);
    }

    #[Test]
    public function it_keeps_a_card_with_a_partial_image_set_in_a_page(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticle('A');
        $this->linkArticle($id, $category, '2024-01-01 00:00:00');
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 400, 250);

        $cards = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 10, 0);

        $this->assertCount(1, $cards);
        $this->assertNull($cards[0]->images->desktopModern);
        $this->assertNull($cards[0]->images->desktopFallback);
        $this->assertNull($cards[0]->images->mobileModern);
        $this->assertEquals(new ImageFile('/uploads/m.jpg', 400, 250), $cards[0]->images->mobileFallback);
    }

    #[Test]
    public function it_returns_one_card_per_article_when_all_four_variants_exist(): void
    {
        $category = $this->insertCategory('PHP');
        $id = $this->insertArticle('A');
        $this->linkArticle($id, $category, '2024-01-01 00:00:00');
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/dm.webp', 800, 500);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/df.jpg', 800, 500);
        $this->insertArticleImage($id, 'mobile.modern', '/uploads/mm.webp', 400, 250);
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/mf.jpg', 400, 250);

        $this->assertCount(1, $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 10, 0));
        $this->assertCount(1, $this->findLatestPerCategory(3)[0]->articles);
    }

    #[Test]
    public function it_returns_all_articles_when_per_category_exceeds_their_number(): void
    {
        $first = $this->insertCategory('First');
        $second = $this->insertCategory('Second');
        $a = $this->insertArticle('a');
        $b = $this->insertArticle('b');
        $c = $this->insertArticle('c');
        $this->linkArticle($a, $first, '2024-01-01 00:00:00');
        $this->linkArticle($b, $first, '2024-01-02 00:00:00');
        $this->linkArticle($c, $second, '2024-01-03 00:00:00');

        $groups = $this->findLatestPerCategory(50);

        $this->assertCount(2, $groups);
        $this->assertSame([$b, $a], $this->ids($groups[0]->articles));
        $this->assertSame([$c], $this->ids($groups[1]->articles));
    }

    #[Test]
    public function it_returns_no_groups_when_per_category_is_zero(): void
    {
        $category = $this->insertCategory('PHP');
        $this->linkArticle($this->insertArticle('a'), $category, '2024-01-01 00:00:00');

        $this->assertSame([], $this->findLatestPerCategory(0));
    }

    #[Test]
    public function it_considers_only_the_200_newest_other_articles_of_a_source_category_for_similar(): void
    {
        $category = $this->insertCategory('PHP');
        $source = $this->insertArticle('source');
        $this->linkArticle($source, $category, '2030-01-01 00:00:00');
        $this->runQuery(
            "INSERT INTO articles (title, slug, announce, content)
            WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 250)
            SELECT CONCAT('bulk-', i), CONCAT('bulk-', i), 'a', 'c' FROM n",
        );
        $this->runQuery(
            "INSERT INTO article_category (article_id, category_id, published_at, views)
            SELECT id, ?, TIMESTAMP('2024-01-01 00:00:00') + INTERVAL id SECOND, 0 FROM articles WHERE title LIKE 'bulk-%'",
            [$category],
        );
        $newestFirst = array_map(
            static fn(array $row): int => (int)$row['article_id'],
            $this->fetchRows('SELECT article_id FROM article_category WHERE article_id <> ? ORDER BY published_at DESC, article_id DESC', [$source]),
        );

        $cards = $this->repository->findSimilar($source, $this->categoriesOf($source), 300);

        $this->assertSame(array_slice($newestFirst, 0, 200), $this->ids($cards));
    }

    #[Test]
    public function it_applies_the_similar_candidate_cap_per_source_category(): void
    {
        $big = $this->insertCategory('Big');
        $small = $this->insertCategory('Small');
        $source = $this->insertArticle('source');
        $this->linkArticle($source, $big, '2030-01-01 00:00:00');
        $this->linkArticle($source, $small, '2030-01-01 00:00:00');
        $this->runQuery(
            "INSERT INTO articles (title, slug, announce, content)
            WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 250)
            SELECT CONCAT('bulk-', i), CONCAT('bulk-', i), 'a', 'c' FROM n",
        );
        $this->runQuery(
            "INSERT INTO article_category (article_id, category_id, published_at, views)
            SELECT id, ?, TIMESTAMP('2024-01-01 00:00:00') + INTERVAL id SECOND, 0 FROM articles WHERE title LIKE 'bulk-%'",
            [$big],
        );
        $old = $this->insertArticle('old-small');
        $this->linkArticle($old, $small, '2000-01-01 00:00:00');

        $ids = $this->ids($this->repository->findSimilar($source, $this->categoriesOf($source), 300));

        $this->assertContains($old, $ids);
        $this->assertCount(201, $ids);
    }

    #[Test]
    public function it_finds_no_latest_articles_for_no_categories_without_a_query(): void
    {
        $this->linkArticle($this->insertArticle(), $this->insertCategory('PHP'), '2024-01-01 00:00:00');
        $before = count($this->log->entries());

        $this->assertSame([], $this->repository->findLatestByCategories([], 3));
        $this->assertCount($before, $this->log->entries());
    }

    #[Test]
    public function it_omits_a_category_given_without_any_article(): void
    {
        $filled = $this->insertCategory('Filled');
        $this->linkArticle($this->insertArticle(), $filled, '2024-01-01 00:00:00');
        $bare = $this->insertCategory('Bare');
        $categories = $this->container()->get(CategoryRepository::class)->findWithArticles(self::CATEGORY_LIMIT);
        $categories[] = new \App\Models\Category($bare, 'Bare', 'bare', 'About Bare');

        $groups = $this->repository->findLatestByCategories($categories, 3);

        $this->assertCount(1, $groups);
        $this->assertSame($filled, $groups[0]->category->id);
    }

    #[Test]
    public function it_caps_each_category_at_the_limit_when_dates_tie_across_categories(): void
    {
        $first = $this->insertCategory('First');
        $second = $this->insertCategory('Second');
        $expected = [];
        for ($n = 1; $n <= 5; $n++) {
            $article = $this->insertArticle("a$n");
            $this->linkArticle($article, $first, '2024-01-01 00:00:00');
            $this->linkArticle($article, $second, '2024-01-01 00:00:00');
            $expected[] = $article;
        }
        $newestThree = array_reverse(array_slice($expected, 2));

        $groups = $this->findLatestPerCategory(3);

        $this->assertSame($newestThree, $this->ids($groups[0]->articles));
        $this->assertSame($newestThree, $this->ids($groups[1]->articles));
    }

    #[Test]
    public function it_pages_a_category_oldest_first_with_ties_by_lower_id(): void
    {
        $category = $this->insertCategory('PHP');
        $old = $this->insertArticle('old');
        $tieLow = $this->insertArticle('tie-low');
        $tieHigh = $this->insertArticle('tie-high');
        $new = $this->insertArticle('new');
        $this->linkArticle($old, $category, '2024-01-01 00:00:00');
        $this->linkArticle($tieLow, $category, '2024-02-01 00:00:00');
        $this->linkArticle($tieHigh, $category, '2024-02-01 00:00:00');
        $this->linkArticle($new, $category, '2024-03-01 00:00:00');

        $cards = $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Asc, 10, 0);

        $this->assertSame([$old, $tieLow, $tieHigh, $new], $this->ids($cards));
    }

    #[Test]
    public function it_sorts_by_the_link_views_ascending_with_ties_by_lower_id(): void
    {
        $category = $this->insertCategory('PHP');
        $low = $this->insertArticleWith('low', 'a', 'c', 1000);
        $high = $this->insertArticleWith('high', 'a', 'c', 1);
        $tieLow = $this->insertArticleWith('tie-low', 'a', 'c', 0);
        $tieHigh = $this->insertArticleWith('tie-high', 'a', 'c', 0);
        $this->linkArticle($low, $category, '2024-01-01 00:00:00', 5);
        $this->linkArticle($high, $category, '2024-01-01 00:00:00', 50);
        $this->linkArticle($tieLow, $category, '2024-01-01 00:00:00', 20);
        $this->linkArticle($tieHigh, $category, '2024-01-01 00:00:00', 20);

        $cards = $this->repository->findPageByCategory($category, ArticleSort::Views, SortDirection::Asc, 10, 0);

        $this->assertSame([$low, $tieLow, $tieHigh, $high], $this->ids($cards));
    }

    /**
     * @return array<string, array{0: ArticleSort}>
     */
    public static function sorts(): array
    {
        return [
            'date' => [ArticleSort::Date],
            'views' => [ArticleSort::Views],
        ];
    }

    #[Test]
    #[DataProvider('sorts')]
    public function it_returns_ascending_as_the_exact_reverse_of_descending_including_ties(ArticleSort $sort): void
    {
        $category = $this->insertCategory('PHP');
        foreach ([0, 1, 1, 1, 2, 2, 3] as $step => $rank) {
            $this->linkArticle($this->insertArticle("A$step"), $category, sprintf('2024-01-%02d 00:00:00', $rank + 1), $rank * 10);
        }

        $desc = $this->ids($this->repository->findPageByCategory($category, $sort, SortDirection::Desc, 50, 0));
        $asc = $this->ids($this->repository->findPageByCategory($category, $sort, SortDirection::Asc, 50, 0));

        $this->assertCount(7, $desc);
        $this->assertSame(array_reverse($desc), $asc);
    }

    #[Test]
    #[DataProvider('sorts')]
    public function it_pages_ascending_without_gaps_or_overlap_across_tied_page_boundaries(ArticleSort $sort): void
    {
        $category = $this->insertCategory('PHP');
        foreach ([5, 5, 5, 5, 5, 1, 9] as $step => $value) {
            $this->linkArticle($this->insertArticle("A$step"), $category, sprintf('2024-01-%02d 00:00:00', $value), $value);
        }
        $all = $this->ids($this->repository->findPageByCategory($category, $sort, SortDirection::Asc, 50, 0));

        $paged = [];
        foreach ([0, 2, 4, 6] as $offset) {
            $paged = array_merge($paged, $this->ids($this->repository->findPageByCategory($category, $sort, SortDirection::Asc, 2, $offset)));
        }

        $this->assertCount(7, $all);
        $this->assertSame($all, $paged);
        $this->assertSame($paged, array_values(array_unique($paged)), 'no article may appear on two pages');
    }

    /**
     * @return array<string, array{0: int, 1: int}>
     */
    public static function invalidWindows(): array
    {
        return [
            'zero limit' => [0, 0],
            'negative limit' => [-1, 0],
            'negative offset' => [10, -1],
        ];
    }

    #[Test]
    #[DataProvider('invalidWindows')]
    public function it_rejects_a_page_window_that_is_out_of_range(int $limit, int $offset): void
    {
        $category = $this->insertCategory('PHP');

        $this->expectException(InvalidArgumentException::class);

        $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, $limit, $offset);
    }

    #[Test]
    public function it_issues_no_statement_for_a_rejected_page_window(): void
    {
        $category = $this->insertCategory('PHP');
        $before = count($this->log->entries());

        try {
            $this->repository->findPageByCategory($category, ArticleSort::Date, SortDirection::Desc, 0, 0);
        } catch (InvalidArgumentException) {
        }

        $this->assertCount($before, $this->log->entries());
    }

    #[Test]
    public function it_issues_no_statement_for_an_empty_category_list(): void
    {
        $category = $this->insertCategory('PHP');
        $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');
        $before = count($this->log->entries());

        $this->assertSame([], $this->repository->findSimilar(1, [], 3));
        $this->assertCount($before, $this->log->entries());
    }

    #[Test]
    public function it_searches_only_the_given_categories(): void
    {
        $c1 = $this->insertCategory('C1');
        $c2 = $this->insertCategory('C2');
        $source = $this->insertArticle('source');
        $inFirst = $this->insertArticle('in-first');
        $inSecond = $this->insertArticle('in-second');
        $this->linkArticle($source, $c1, '2024-01-01 00:00:00');
        $this->linkArticle($source, $c2, '2024-01-01 00:00:00');
        $this->linkArticle($inFirst, $c1, '2024-01-02 00:00:00');
        $this->linkArticle($inSecond, $c2, '2024-01-03 00:00:00');
        $onlyFirst = array_values(array_filter(
            $this->categoriesOf($source),
            static fn(Category $category): bool => $category->id === $c1,
        ));

        $ids = $this->ids($this->repository->findSimilar($source, $onlyFirst, 10));

        $this->assertSame([$inFirst], $ids);
    }

    #[Test]
    public function it_returns_nothing_for_a_zero_limit(): void
    {
        $category = $this->insertCategory('C');
        $source = $this->insertArticle();
        $this->linkArticle($source, $category, '2024-01-01 00:00:00');
        $this->linkArticle($this->insertArticle(), $category, '2024-01-02 00:00:00');

        $this->assertSame([], $this->repository->findSimilar($source, $this->categoriesOf($source), 0));
    }

    #[Test]
    public function it_breaks_a_tie_on_shared_count_and_date_by_the_higher_id(): void
    {
        $c1 = $this->insertCategory('C1');
        $c2 = $this->insertCategory('C2');
        $source = $this->insertArticle();
        $low = $this->insertArticle();
        $high = $this->insertArticle();
        $this->linkArticle($source, $c1, '2024-01-01 00:00:00');
        $this->linkArticle($source, $c2, '2024-01-01 00:00:00');
        foreach ([$low, $high] as $id) {
            $this->linkArticle($id, $c1, '2024-05-05 00:00:00');
            $this->linkArticle($id, $c2, '2024-05-05 00:00:00');
        }

        $this->assertSame([$high, $low], $this->ids($this->repository->findSimilar($source, $this->categoriesOf($source), 10)));
    }

    #[Test]
    public function it_counts_a_shared_category_only_inside_its_200_newest_candidates(): void
    {
        $big = $this->insertCategory('Big');
        $small = $this->insertCategory('Small');
        $source = $this->insertArticle('source');
        $this->linkArticle($source, $big, '2030-01-01 00:00:00');
        $this->linkArticle($source, $small, '2030-01-01 00:00:00');
        $this->bulkLink($big, 250);
        $outsideCap = (int)$this->fetchValue("SELECT id FROM articles WHERE title = 'bulk-1'");
        $insideCap = (int)$this->fetchValue("SELECT id FROM articles WHERE title = 'bulk-250'");
        $this->linkArticle($outsideCap, $small, '2031-01-01 00:00:00');
        $this->linkArticle($insideCap, $small, '2024-01-01 00:00:00');

        $ids = $this->ids($this->repository->findSimilar($source, $this->categoriesOf($source), 300));

        $this->assertSame($insideCap, $ids[0], 'shares both categories');
        $this->assertContains($outsideCap, $ids);
        $this->assertSame(1, count(array_keys($ids, $outsideCap, true)), 'listed once');
        $this->assertGreaterThan(array_search($insideCap, $ids, true), array_search($outsideCap, $ids, true), 'shares only Small');
    }

    private function bulkLink(int $category, int $count): void
    {
        $this->runQuery(
            "INSERT INTO articles (title, slug, announce, content)
            WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < $count)
            SELECT CONCAT('bulk-', i), CONCAT('bulk-', i), 'a', 'c' FROM n",
        );
        $this->runQuery(
            "INSERT INTO article_category (article_id, category_id, published_at, views)
            SELECT id, ?, TIMESTAMP('2024-01-01 00:00:00') + INTERVAL id SECOND, 0 FROM articles WHERE title LIKE 'bulk-%'",
            [$category],
        );
    }

    /**
     * @return list<Category>
     */
    private function categoriesOf(int $articleId): array
    {
        return $this->container()->get(CategoryRepository::class)->findByArticleId($articleId);
    }

    private function storedViews(int $id): int
    {
        return (int)$this->fetchValue('SELECT views FROM articles WHERE id = ?', [$id]);
    }

    /**
     * @return list<CategoryLatestArticles>
     */
    private function findLatestPerCategory(int $perCategory): array
    {
        $categories = $this->container()->get(CategoryRepository::class)->findWithArticles(self::CATEGORY_LIMIT);

        return $this->repository->findLatestByCategories($categories, $perCategory);
    }

    /**
     * @param list<ArticleCard> $cards
     * @return list<int>
     */
    private function ids(array $cards): array
    {
        return array_map(static fn(ArticleCard $card): int => $card->id, $cards);
    }

    #[Test]
    public function it_reports_zero_as_the_highest_id_of_an_empty_table(): void
    {
        $this->assertSame(0, $this->repository->findMaxId());
    }

    #[Test]
    public function it_reports_the_highest_article_id(): void
    {
        $this->insertArticle();
        $last = $this->insertArticle();

        $this->assertSame($last, $this->repository->findMaxId());
    }

    #[Test]
    public function it_lists_slugs_by_id_range_after_exclusive_through_inclusive_in_id_order(): void
    {
        $slugs = [];
        for ($id = 1; $id <= 6; $id++) {
            $slugs[$id] = $this->readArticleSlug($this->insertArticle());
        }

        $this->assertSame([$slugs[1], $slugs[2], $slugs[3]], $this->repository->findSlugsByIdRange(0, 3));
        $this->assertSame([$slugs[3], $slugs[4]], $this->repository->findSlugsByIdRange(2, 4));
        $this->assertSame([$slugs[6]], $this->repository->findSlugsByIdRange(5, 100));
    }

    #[Test]
    public function it_skips_missing_ids_in_a_range_and_returns_nothing_for_an_empty_one(): void
    {
        foreach ([1, 2, 3, 7] as $id) {
            $this->pdo()
                ->prepare('INSERT INTO articles (id, title, slug, announce, content) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, "T$id", "slug-$id", 'A', 'C']);
        }

        $this->assertSame(['slug-1', 'slug-2', 'slug-3'], $this->repository->findSlugsByIdRange(0, 6));
        $this->assertSame([], $this->repository->findSlugsByIdRange(3, 6));
        $this->assertSame([], $this->repository->findSlugsByIdRange(5, 5));
    }
}
