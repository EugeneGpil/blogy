<?php

declare(strict_types=1);

namespace Tests\Controller;

use App\Controller\CategoryController;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use App\Ship\Http\ExceptionHandler;
use App\Ship\Http\NotFoundException;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\Http\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;
use Throwable;

final class CategoryControllerTest extends DatabaseTestCase
{
    private RecordingQueryLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->log = new RecordingQueryLog();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidSlugs(): array
    {
        return [
            'upper case' => ['Web-Dev'],
            'underscore' => ['web_dev'],
            'leading hyphen' => ['-web'],
            'double hyphen' => ['web--dev'],
            'encoded letter' => ['we%62-dev'],
            'sub path' => ['web-dev/extra'],
            'empty' => [''],
        ];
    }

    #[Test]
    #[DataProvider('invalidSlugs')]
    public function it_answers_404_in_the_error_layout_for_a_bad_slug_without_a_query(string $slug): void
    {
        $this->seedCategory(1);

        $response = $this->get($slug);

        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('Page not found', $response->body);
        $this->assertStringContainsString('<header', $response->body);
        $this->assertStringContainsString('<footer', $response->body);
        $this->assertCount(0, $this->log->entries());
    }

    #[Test]
    public function it_answers_404_for_the_old_id_url_without_a_query(): void
    {
        $category = $this->insertCategory('Web Dev', 'web-dev');

        $response = $this->dispatch(new Request(['id' => (string)$category], 'GET', '/category'));

        $this->assertSame(404, $response->status);
        $this->assertCount(0, $this->log->entries());
    }

    #[Test]
    public function it_answers_404_for_a_missing_category_after_one_query(): void
    {
        $response = $this->get('no-such-category');

        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('Page not found', $response->body);
        $this->assertCount(1, $this->log->entries());
    }

    #[Test]
    public function it_throws_not_found_for_a_missing_category_after_one_query(): void
    {
        try {
            $this->dispatchRaw(new Request([], 'GET', '/category/no-such-category'));
            $this->fail('NotFoundException expected');
        } catch (NotFoundException) {
            $this->assertCount(1, $this->log->entries());
        }
    }

    #[Test]
    public function it_throws_not_found_when_the_request_has_no_slug(): void
    {
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);

        $this->expectException(NotFoundException::class);

        $container->get(CategoryController::class)->__invoke(new Request([], 'GET', '/category'));
    }

    #[Test]
    public function it_answers_200_html_with_the_name_description_and_three_queries(): void
    {
        $category = $this->seedCategory(3);

        $response = $this->get($category);

        $this->assertSame(200, $response->status);
        $this->assertStringStartsWith('text/html', $response->headers['Content-Type']);
        $this->assertStringContainsString('<h1', $response->body);
        $this->assertStringContainsString('Web Dev', $response->body);
        $this->assertStringContainsString('About Web Dev', $response->body);
        $this->assertCount(3, $this->log->entries());
    }

    #[Test]
    public function it_shows_an_empty_category_with_the_message_no_pagination_and_two_queries(): void
    {
        $this->insertCategory('Empty');

        $response = $this->get('empty');

        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('No articles yet', $response->body);
        $this->assertStringNotContainsString('class="pagination"', $response->body);
        $this->assertSame(0, substr_count($response->body, 'class="article-card '));
        $this->assertCount(2, $this->log->entries());
    }

    #[Test]
    public function it_does_not_show_the_empty_message_when_articles_exist(): void
    {
        $category = $this->seedCategory(1);

        $this->assertStringNotContainsString('No articles yet', $this->get($category)->body);
    }

    #[Test]
    public function it_links_every_card_to_its_article_with_the_id_in_the_query(): void
    {
        $category = $this->seedCategory(3);

        $body = $this->get($category)->body;

        // Matches each card link, e.g. href="/article/article-42" -> captures 42.
        preg_match_all('/href="\/article\/article-(\d+)"/', $body, $matches);
        $this->assertCount(9, $matches[1], 'image, title and more link per card');
        $this->assertCount(3, array_unique($matches[1]));
    }

    #[Test]
    public function it_links_the_logo_to_the_home_page(): void
    {
        $category = $this->seedCategory(1);

        $this->assertStringContainsString('class="header__logo" href="/"', $this->get($category)->body);
    }

    #[Test]
    public function it_renders_no_pagination_for_a_single_page(): void
    {
        $category = $this->seedCategory(12);

        $body = $this->get($category)->body;

        $this->assertSame(12, substr_count($body, 'class="article-card '));
        $this->assertStringNotContainsString('class="pagination"', $body);
    }

    #[Test]
    public function it_renders_twelve_cards_and_the_pagination_on_the_first_page(): void
    {
        $category = $this->seedCategory(30);

        $body = $this->get($category)->body;

        $this->assertSame(12, substr_count($body, 'class="article-card '));
        $this->assertStringContainsString('class="pagination"', $body);
        $this->assertStringContainsString('T-30', $body);
        $this->assertStringContainsString('T-19', $body);
        $this->assertStringNotContainsString('T-18', $body);
        // Matches the current pagination link for page 1: <a class="pagination__link pagination__link--current" href="...">1</a> -> match
        $this->assertSame(1, preg_match('/pagination__link--current[^>]*>\s*1\s*</', $body));
    }

    #[Test]
    public function it_hides_no_card_on_the_category_page(): void
    {
        $category = $this->seedCategory(30);

        $body = $this->get($category)->body;

        $this->assertStringNotContainsString('article-grid__item--spare', $body);
    }

    #[Test]
    public function it_serves_the_requested_page(): void
    {
        $category = $this->seedCategory(30);

        $body = $this->get($category, ['page' => '2'])->body;

        $this->assertSame(12, substr_count($body, 'class="article-card '));
        $this->assertStringContainsString('T-18', $body);
        $this->assertStringContainsString('T-07', $body);
        $this->assertStringNotContainsString('T-19', $body);
        // Matches the current pagination link for page 2: <a class="pagination__link pagination__link--current" href="...">2</a> -> match
        $this->assertSame(1, preg_match('/pagination__link--current[^>]*>\s*2\s*</', $body));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function pagesFallingBackToOne(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-3'],
            'letters' => ['abc'],
            'empty' => [''],
            'decimal' => ['1.5'],
            'array' => [['2']],
        ];
    }

    #[Test]
    #[DataProvider('pagesFallingBackToOne')]
    public function it_falls_back_to_page_one_for_a_bad_page(mixed $page): void
    {
        $category = $this->seedCategory(30);

        $body = $this->get($category, ['page' => $page])->body;

        $this->assertStringContainsString('T-30', $body);
        $this->assertStringNotContainsString('T-18', $body);
        // Matches the current pagination link for page 1: <a class="pagination__link pagination__link--current" href="...">1</a> -> match
        $this->assertSame(1, preg_match('/pagination__link--current[^>]*>\s*1\s*</', $body));
    }

    #[Test]
    public function it_serves_the_last_page_for_a_page_past_the_end(): void
    {
        $category = $this->seedCategory(30);

        $response = $this->get($category, ['page' => '99']);

        $this->assertSame(200, $response->status);
        $this->assertSame(6, substr_count($response->body, 'class="article-card '));
        $this->assertStringContainsString('T-06', $response->body);
        $this->assertStringContainsString('T-01', $response->body);
        $this->assertStringNotContainsString('T-07', $response->body);
        // Matches the current pagination link for page 3: <a class="pagination__link pagination__link--current" href="...">3</a> -> match
        $this->assertSame(1, preg_match('/pagination__link--current[^>]*>\s*3\s*</', $response->body));
    }

    #[Test]
    public function it_serves_the_last_page_for_the_largest_page_number(): void
    {
        $category = $this->seedCategory(30);

        $response = $this->get($category, ['page' => '99999999999999999999']);

        $this->assertSame(200, $response->status);
        $this->assertSame(6, substr_count($response->body, 'class="article-card '));
    }

    #[Test]
    public function it_defaults_to_the_latest_first_descending_order(): void
    {
        $category = $this->seedCategory(5);

        $body = $this->get($category)->body;

        $this->assertLessThan(strpos($body, 'T-04'), strpos($body, 'T-05'));
        // Matches the active sort link with a down arrow: <a class="sort__link sort__link--current" ...>Latest &darr; -> match
        $this->assertSame(1, preg_match('/<a[^>]*sort__link--current[^>]*>\s*Latest\s*&darr;/', $body));
        $this->assertSame(1, substr_count($body, '&darr;'));
        $this->assertSame(0, substr_count($body, '&uarr;'));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function sortsFallingBackToDate(): array
    {
        return [
            'unknown' => ['zzz'],
            'upper case' => ['VIEWS'],
            'trailing space' => ['views '],
            'empty' => [''],
            'array' => [['views']],
            'sql fragment' => ['views; DROP TABLE articles'],
        ];
    }

    #[Test]
    #[DataProvider('sortsFallingBackToDate')]
    public function it_falls_back_to_the_date_sort_for_an_unknown_sort(mixed $sort): void
    {
        $category = $this->seedCategory(5);

        $response = $this->get($category, ['sort' => $sort]);

        $this->assertSame(200, $response->status);
        // Matches the active sort link labelled Latest: <a class="sort__link sort__link--current" ...>Latest -> match
        $this->assertSame(1, preg_match('/<a[^>]*sort__link--current[^>]*>\s*Latest/', $response->body));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function ordersFallingBackToDesc(): array
    {
        return [
            'upper case' => ['ASC'],
            'unknown' => ['up'],
            'trailing space' => ['asc '],
            'empty' => [''],
            'array' => [['asc']],
        ];
    }

    #[Test]
    #[DataProvider('ordersFallingBackToDesc')]
    public function it_falls_back_to_descending_for_an_unknown_order(mixed $order): void
    {
        $category = $this->seedCategory(5);

        $body = $this->get($category, ['order' => $order])->body;

        $this->assertLessThan(strpos($body, 'T-04'), strpos($body, 'T-05'));
        $this->assertSame(1, substr_count($body, '&darr;'));
        $this->assertSame(0, substr_count($body, '&uarr;'));
    }

    #[Test]
    public function it_lists_oldest_first_for_an_ascending_date_sort_with_an_up_arrow(): void
    {
        $category = $this->seedCategory(30);

        $body = $this->get($category, ['sort' => 'date', 'order' => 'asc'])->body;

        $this->assertStringContainsString('T-01', $body);
        $this->assertStringContainsString('T-12', $body);
        $this->assertStringNotContainsString('T-13', $body);
        $this->assertLessThan(strpos($body, 'T-02'), strpos($body, 'T-01'));
        // Matches the active sort link with an up arrow: <a class="sort__link sort__link--current" ...>Latest &uarr; -> match
        $this->assertSame(1, preg_match('/<a[^>]*sort__link--current[^>]*>\s*Latest\s*&uarr;/', $body));
        $this->assertSame(1, substr_count($body, '&uarr;'));
        $this->assertSame(0, substr_count($body, '&darr;'));
    }

    #[Test]
    public function it_sorts_by_the_link_views_and_marks_that_link_current(): void
    {
        $category = $this->insertCategory('PHP');
        $this->linkArticle($this->insertArticle('Quiet'), $category, '2024-01-03 00:00:00', 1);
        $this->linkArticle($this->insertArticle('Popular'), $category, '2024-01-01 00:00:00', 99);
        $this->linkArticle($this->insertArticle('Middle'), $category, '2024-01-02 00:00:00', 50);

        $desc = $this->get('php', ['sort' => 'views'])->body;
        $asc = $this->get('php', ['sort' => 'views', 'order' => 'asc'])->body;

        $this->assertLessThan(strpos($desc, 'Middle'), strpos($desc, 'Popular'));
        $this->assertLessThan(strpos($desc, 'Quiet'), strpos($desc, 'Middle'));
        $this->assertLessThan(strpos($asc, 'Middle'), strpos($asc, 'Quiet'));
        $this->assertLessThan(strpos($asc, 'Popular'), strpos($asc, 'Middle'));
        // Matches the active sort link with a down arrow: <a class="sort__link sort__link--current" ...>Most viewed &darr; -> match
        $this->assertSame(1, preg_match('/<a[^>]*sort__link--current[^>]*>\s*Most viewed\s*&darr;/', $desc));
        // Matches the active sort link with an up arrow: <a class="sort__link sort__link--current" ...>Most viewed &uarr; -> match
        $this->assertSame(1, preg_match('/<a[^>]*sort__link--current[^>]*>\s*Most viewed\s*&uarr;/', $asc));
    }

    #[Test]
    public function it_links_the_current_sort_to_the_opposite_order_and_the_other_to_descending_without_a_page(): void
    {
        $category = $this->seedCategory(30);

        $body = $this->get($category, ['sort' => 'date', 'order' => 'desc', 'page' => '2'])->body;

        $this->assertStringContainsString("href=\"/category/$category?sort=date&amp;order=asc\"", $body);
        $this->assertStringContainsString("href=\"/category/$category?sort=views&amp;order=desc\"", $body);
        $this->assertStringNotContainsString('sort=date&amp;order=asc&amp;page', $body);
        $this->assertStringNotContainsString('sort=views&amp;order=desc&amp;page', $body);
    }

    #[Test]
    public function it_keeps_sort_and_order_in_every_pagination_link_and_always_writes_the_page(): void
    {
        $category = $this->seedCategory(30);

        $body = $this->get($category, ['sort' => 'views', 'order' => 'asc'])->body;

        // Matches the href of any pagination link, class before or after href: <a class="pagination__link" href="/category/x?page=2"> -> /category/x?page=2 (capture group 1 or 2)
        preg_match_all('/<a[^>]*pagination__link[^>]*href="([^"]*)"|<a[^>]*href="([^"]*)"[^>]*pagination__link/', $body, $matches);
        $hrefs = array_values(array_filter(array_merge($matches[1], $matches[2])));
        $this->assertNotEmpty($hrefs);
        foreach ($hrefs as $href) {
            $this->assertStringStartsWith("/category/$category?sort=views&amp;order=asc&amp;page=", $href);
        }
        $this->assertStringContainsString("href=\"/category/$category?sort=views&amp;order=asc&amp;page=1\"", $body);
        $this->assertStringContainsString("href=\"/category/$category?sort=views&amp;order=asc&amp;page=2\"", $body);
        $this->assertStringContainsString("href=\"/category/$category?sort=views&amp;order=asc&amp;page=3\"", $body);
    }

    #[Test]
    public function it_links_to_neighbours_only_where_they_exist(): void
    {
        $category = $this->seedCategory(30);

        $first = $this->get($category, ['page' => '1'])->body;
        $last = $this->get($category, ['page' => '3'])->body;

        $this->assertStringNotContainsString('page=0', $first);
        $this->assertStringNotContainsString('page=4', $first);
        $this->assertStringNotContainsString('page=0', $last);
        $this->assertStringNotContainsString('page=4', $last);
        $this->assertStringContainsString('page=2', $first);
        $this->assertStringContainsString('page=2', $last);
    }

    #[Test]
    public function it_pages_ascending_without_overlap(): void
    {
        $category = $this->seedCategory(30);

        $first = $this->get($category, ['order' => 'asc', 'page' => '1'])->body;
        $second = $this->get($category, ['order' => 'asc', 'page' => '2'])->body;

        $this->assertStringContainsString('T-12', $first);
        $this->assertStringNotContainsString('T-13', $first);
        $this->assertStringContainsString('T-13', $second);
        $this->assertStringNotContainsString('T-12', $second);
    }

    #[Test]
    public function it_escapes_a_script_in_the_category_name(): void
    {
        $category = $this->insertCategory('a <script>alert(1)</script> name', 'script-name');
        $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');

        $body = $this->get('script-name')->body;

        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringContainsString('a &lt;script&gt;alert(1)&lt;/script&gt; name', $body);
    }

    #[Test]
    public function it_escapes_a_script_in_an_article_title(): void
    {
        $category = $this->insertCategory('PHP');
        $this->linkArticle($this->insertArticle('x <script>alert(1)</script>'), $category, '2024-01-01 00:00:00');

        $body = $this->get('php')->body;

        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringContainsString('x &lt;script&gt;', $body);
    }

    #[Test]
    public function it_renders_no_inline_styles(): void
    {
        $category = $this->seedCategory(30);

        $this->assertStringNotContainsString('style=', $this->get($category)->body);
    }

    #[Test]
    public function it_links_each_card_to_its_article(): void
    {
        $category = $this->insertCategory('PHP');
        $article = $this->insertArticle('Linked');
        $this->linkArticle($article, $category, '2024-01-01 00:00:00');

        $this->assertStringContainsString("href=\"/article/article-$article\"", $this->get('php')->body);
    }

    #[Test]
    public function it_answers_405_for_post(): void
    {
        $category = $this->seedCategory(1);

        $response = $this->dispatch(new Request([], 'POST', "/category/$category"));

        $this->assertSame(405, $response->status);
        $this->assertSame('GET, HEAD', $response->headers['Allow']);
    }

    #[Test]
    public function it_serves_head_like_get(): void
    {
        $category = $this->seedCategory(2);

        $response = $this->dispatch(new Request([], 'HEAD', "/category/$category"));

        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('T-02', $response->body);
    }

    #[Test]
    public function it_renders_thirteen_articles_as_twelve_and_one_over_two_pages(): void
    {
        $category = $this->seedCategory(13);

        $first = $this->get($category)->body;
        $second = $this->get($category, ['page' => '2'])->body;

        $this->assertSame(12, substr_count($first, 'class="article-card '));
        $this->assertSame(1, substr_count($second, 'class="article-card '));
        $this->assertStringContainsString('class="pagination"', $first);
        $this->assertStringContainsString('T-01', $second);
    }

    #[Test]
    public function it_renders_the_pagination_arrows_with_their_aria_labels(): void
    {
        $category = $this->seedCategory(30);

        $first = $this->get($category, ['page' => '1'])->body;
        $middle = $this->get($category, ['page' => '2'])->body;
        $last = $this->get($category, ['page' => '3'])->body;

        $this->assertStringNotContainsString('aria-label="Previous page"', $first);
        $this->assertStringContainsString('aria-label="Next page"', $first);
        // Matches the previous arrow: <a aria-label="Previous page">&laquo;</a> -> match
        $this->assertSame(1, preg_match('/aria-label="Previous page">&laquo;</', $middle));
        // Matches the next arrow: <a aria-label="Next page">&raquo;</a> -> match
        $this->assertSame(1, preg_match('/aria-label="Next page">&raquo;</', $middle));
        // Matches the previous link pointing to page 2: <a href="/category/x?page=2" aria-label="Previous page"> -> match
        $this->assertSame(1, preg_match('/href="[^"]*page=2"[^>]*aria-label="Previous page"/', $last));
        $this->assertStringNotContainsString('aria-label="Next page"', $last);
        $this->assertStringContainsString('aria-current="page"', $middle);
    }

    #[Test]
    public function it_shows_the_empty_message_without_sort_links_for_any_order(): void
    {
        $this->insertCategory('Empty');

        $body = $this->get('empty', ['sort' => 'views', 'order' => 'asc'])->body;

        $this->assertStringContainsString('No articles yet', $body);
        $this->assertStringNotContainsString('class="sort"', $body);
        $this->assertStringNotContainsString('class="pagination"', $body);
        $this->assertCount(2, $this->log->entries());
    }

    #[Test]
    public function it_serves_the_last_page_ascending_by_views_with_the_most_viewed_article(): void
    {
        $category = $this->seedCategory(30);

        $body = $this->get($category, ['sort' => 'views', 'order' => 'asc', 'page' => '9'])->body;

        $this->assertSame(6, substr_count($body, 'class="article-card '));
        $this->assertStringContainsString('T-30', $body);
        $this->assertStringContainsString('T-25', $body);
        $this->assertStringNotContainsString('T-24', $body);
        $this->assertLessThan(strpos($body, 'T-30'), strpos($body, 'T-25'));
        // Matches the current pagination link for page 3: <a class="pagination__link pagination__link--current" href="...">3</a> -> match
        $this->assertSame(1, preg_match('/pagination__link--current[^>]*>\s*3\s*</', $body));
    }

    #[Test]
    public function it_serves_head_with_an_order_like_get(): void
    {
        $category = $this->seedCategory(2);

        $response = $this->dispatch(new Request(['order' => 'asc'], 'HEAD', "/category/$category"));

        $this->assertSame(200, $response->status);
        $this->assertLessThan(strpos($response->body, 'T-02'), strpos($response->body, 'T-01'));
    }

    /**
     * @param string $slug
     * @param array<string, mixed> $query
     * @return Response
     */
    private function get(string $slug, array $query = []): Response
    {
        return $this->dispatch(new Request($query, 'GET', "/category/$slug"));
    }

    private function dispatch(Request $request): Response
    {
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);

        try {
            return $container->get(Router::class)->dispatch($request);
        } catch (Throwable $e) {
            return $container->get(ExceptionHandler::class)->toResponse($e);
        }
    }

    private function dispatchRaw(Request $request): Response
    {
        $container = $this->container();
        $container->bind(QueryLog::class, fn(): QueryLog => $this->log);

        return $container->get(Router::class)->dispatch($request);
    }

    private function seedCategory(int $articles): string
    {
        $category = $this->insertCategory('Web Dev', 'web-dev');
        for ($i = 1; $i <= $articles; $i++) {
            $id = $this->insertArticle(sprintf('T-%02d', $i));
            $this->linkArticle($id, $category, sprintf('2024-01-01 00:%02d:00', $i), $i);
        }

        return 'web-dev';
    }
}
