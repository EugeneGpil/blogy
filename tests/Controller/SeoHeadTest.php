<?php

declare(strict_types=1);

namespace Tests\Controller;

use App\Ship\Http\ExceptionHandler;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\Http\Router;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;
use Throwable;

final class SeoHeadTest extends DatabaseTestCase
{
    private const string BASE = 'http://blogy.lc';

    private string|false $savedAppUrl = false;
    private string|false $savedDebug = false;
    private string $savedErrorLog = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->savedErrorLog = (string)ini_set('error_log', '/dev/null');
        $this->savedAppUrl = getenv('APP_URL');
        $this->savedDebug = getenv('APP_DEBUG');
        putenv('APP_URL=' . self::BASE);
        putenv('APP_DEBUG=0');
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->savedErrorLog);
        putenv($this->savedAppUrl === false ? 'APP_URL' : "APP_URL=$this->savedAppUrl");
        putenv($this->savedDebug === false ? 'APP_DEBUG' : "APP_DEBUG=$this->savedDebug");
        parent::tearDown();
    }

    #[Test]
    public function it_gives_the_home_page_its_title_description_canonical_and_robots(): void
    {
        $head = $this->head('/');

        $this->assertSame('Blogy - latest articles by category', $head->title());
        $this->assertNotSame('', $head->meta('name', 'description'));
        $this->assertSame('index,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/'], $head->links('canonical'));
        $this->assertSame([], $head->links('prev'));
        $this->assertSame([], $head->links('next'));
    }

    #[Test]
    public function it_gives_the_home_page_open_graph_and_twitter_summary_tags_without_an_image(): void
    {
        $head = $this->head('/');

        $this->assertSame('Blogy - latest articles by category', $head->meta('property', 'og:title'));
        $this->assertSame($head->meta('name', 'description'), $head->meta('property', 'og:description'));
        $this->assertSame('website', $head->meta('property', 'og:type'));
        $this->assertSame(self::BASE . '/', $head->meta('property', 'og:url'));
        $this->assertNull($head->meta('property', 'og:image'));
        $this->assertNull($head->meta('name', 'twitter:image'));
        $this->assertSame('summary', $head->meta('name', 'twitter:card'));
        $this->assertSame(0, $head->countJsonLd());
    }

    #[Test]
    public function it_takes_the_home_urls_from_app_url_with_a_trailing_slash(): void
    {
        putenv('APP_URL=' . self::BASE . '/');

        $head = $this->head('/');

        $this->assertSame([self::BASE . '/'], $head->links('canonical'));
        $this->assertSame(self::BASE . '/', $head->meta('property', 'og:url'));
    }

    #[Test]
    public function it_fails_with_500_and_a_noindex_error_page_when_app_url_is_missing(): void
    {
        putenv('APP_URL');

        $response = $this->get('/');

        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('Server error', $response->body);
    }

    #[Test]
    public function it_gives_the_first_category_page_a_clean_canonical_and_a_next_link(): void
    {
        $this->seedCategory(40);

        $head = $this->head('/category/web-dev');

        $this->assertSame('Web Dev - Blogy', $head->title());
        $this->assertSame('About Web Dev', $head->meta('name', 'description'));
        $this->assertSame('index,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/category/web-dev'], $head->links('canonical'));
        $this->assertSame([], $head->links('prev'));
        $this->assertSame([self::BASE . '/category/web-dev?page=2'], $head->links('next'));
        $this->assertSame(self::BASE . '/category/web-dev', $head->meta('property', 'og:url'));
    }

    #[Test]
    public function it_gives_the_second_category_page_its_own_canonical_and_both_neighbours(): void
    {
        $this->seedCategory(40);

        $head = $this->head('/category/web-dev', ['page' => '2']);

        $this->assertSame('Web Dev - page 2 - Blogy', $head->title());
        $this->assertSame('index,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/category/web-dev?page=2'], $head->links('canonical'));
        $this->assertSame([self::BASE . '/category/web-dev'], $head->links('prev'));
        $this->assertSame([self::BASE . '/category/web-dev?page=3'], $head->links('next'));
    }

    #[Test]
    public function it_gives_the_last_category_page_no_next_link(): void
    {
        $this->seedCategory(40);

        $head = $this->head('/category/web-dev', ['page' => '999']);

        $this->assertSame([], $head->links('next'));
        $this->assertCount(1, $head->links('prev'));
        $this->assertStringNotContainsString('page=999', $head->links('canonical')[0]);
    }

    #[Test]
    public function it_gives_a_single_page_category_no_neighbours(): void
    {
        $this->seedCategory(3);

        $head = $this->head('/category/web-dev');

        $this->assertSame([], $head->links('prev'));
        $this->assertSame([], $head->links('next'));
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function defaultOrderQueries(): array
    {
        return [
            'no query' => [[]],
            'explicit default order' => [['sort' => 'date', 'order' => 'desc']],
            'unknown sort falls back to the default' => [['sort' => 'bogus']],
            'unknown order falls back to desc' => [['order' => 'sideways']],
        ];
    }

    /**
     * @param array<string, string> $query
     */
    #[Test]
    #[DataProvider('defaultOrderQueries')]
    public function it_indexes_a_category_page_in_the_default_order(array $query): void
    {
        $this->seedCategory(3);

        $head = $this->head('/category/web-dev', $query);

        $this->assertSame('index,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/category/web-dev'], $head->links('canonical'));
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function sortedQueries(): array
    {
        return [
            'views descending' => [['sort' => 'views']],
            'views ascending' => [['sort' => 'views', 'order' => 'asc']],
            'date ascending' => [['sort' => 'date', 'order' => 'asc']],
            'ascending only' => [['order' => 'asc']],
        ];
    }

    /**
     * @param array<string, string> $query
     */
    #[Test]
    #[DataProvider('sortedQueries')]
    public function it_keeps_a_sorted_category_page_out_of_the_index_with_the_default_order_canonical(array $query): void
    {
        $this->seedCategory(40);

        $head = $this->head('/category/web-dev', $query);

        $this->assertSame('noindex,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/category/web-dev'], $head->links('canonical'));
        $this->assertSame([], $head->links('prev'));
        $this->assertSame([], $head->links('next'));
    }

    #[Test]
    public function it_points_a_sorted_later_page_at_the_default_order_of_that_page(): void
    {
        $this->seedCategory(40);

        $head = $this->head('/category/web-dev', ['sort' => 'views', 'order' => 'asc', 'page' => '2']);

        $this->assertSame('noindex,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/category/web-dev?page=2'], $head->links('canonical'));
        $this->assertSame([], $head->links('prev'));
        $this->assertSame([], $head->links('next'));
    }

    #[Test]
    public function it_keeps_the_seo_tags_on_a_head_request(): void
    {
        $this->seedCategory(1);

        $response = $this->dispatch(new Request([], 'HEAD', '/category/web-dev'));

        $this->assertSame(200, $response->status);
        $head = new HeadReader($response->body);
        $this->assertSame('Web Dev - Blogy', $head->title());
        $this->assertSame([self::BASE . '/category/web-dev'], $head->links('canonical'));
    }

    #[Test]
    public function it_clamps_a_page_past_the_last_and_canonicalises_the_last_page(): void
    {
        $this->seedCategory(40);

        $head = $this->head('/category/web-dev', ['page' => '999']);

        $this->assertSame('index,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/category/web-dev?page=4'], $head->links('canonical'));
        $this->assertSame([self::BASE . '/category/web-dev?page=3'], $head->links('prev'));
        $this->assertSame([], $head->links('next'));
    }

    #[Test]
    public function it_indexes_a_category_page_whose_order_is_invalid(): void
    {
        $this->seedCategory(5);

        $head = $this->head('/category/web-dev', ['order' => 'sideways']);

        $this->assertSame('index,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/category/web-dev'], $head->links('canonical'));
    }

    #[Test]
    public function it_noindexes_views_sorting_with_an_invalid_order_that_falls_back_to_descending(): void
    {
        $this->seedCategory(5);

        $head = $this->head('/category/web-dev', ['sort' => 'views', 'order' => 'sideways']);

        $this->assertSame('noindex,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . '/category/web-dev'], $head->links('canonical'));
    }

    #[Test]
    public function it_serves_an_article_without_categories_or_images_with_a_summary_card(): void
    {
        $slug = $this->seedArticle('Lonely', 'Just me', null);

        $head = $this->head("/article/$slug");

        $this->assertSame('Lonely - Blogy', $head->title());
        $this->assertSame('summary', $head->meta('name', 'twitter:card'));
        $this->assertNull($head->meta('property', 'og:image'));
        $this->assertSame(1, $head->countJsonLd());
        $this->assertArrayNotHasKey('datePublished', $head->decodeJsonLd());
        $this->assertArrayNotHasKey('image', $head->decodeJsonLd());
    }

    #[Test]
    public function it_escapes_a_hostile_category_name_in_the_head(): void
    {
        $category = $this->insertCategory('a"><script>alert(1)</script>', 'evil');
        $this->linkArticle($this->insertArticle(), $category, '2024-01-01 00:00:00');

        $response = $this->get('/category/evil');

        $this->assertSame(200, $response->status);
        $this->assertStringNotContainsString('<script>', $response->body);
        $this->assertStringNotContainsString('"><script', $response->body);
        $this->assertSame('a"><script>alert(1)</script> - Blogy', (new HeadReader($response->body))->title());
    }

    #[Test]
    public function it_gives_an_article_its_title_description_canonical_and_article_type(): void
    {
        $slug = $this->seedArticle('Golden River', 'The river story.');

        $head = $this->head("/article/$slug");

        $this->assertSame('Golden River - Blogy', $head->title());
        $this->assertSame('The river story.', $head->meta('name', 'description'));
        $this->assertSame('index,follow', $head->meta('name', 'robots'));
        $this->assertSame([self::BASE . "/article/$slug"], $head->links('canonical'));
        $this->assertSame('article', $head->meta('property', 'og:type'));
        $this->assertSame('Golden River - Blogy', $head->meta('property', 'og:title'));
        $this->assertSame(self::BASE . "/article/$slug", $head->meta('property', 'og:url'));
        $this->assertSame([], $head->links('prev'));
        $this->assertSame([], $head->links('next'));
    }

    #[Test]
    public function it_cuts_a_long_announce_in_the_article_description(): void
    {
        $slug = $this->seedArticle('Long', str_repeat('x', 400));

        $description = (string)$this->head("/article/$slug")->meta('name', 'description');

        $this->assertSame(160, mb_strlen($description));
        $this->assertStringEndsWith('...', $description);
    }

    #[Test]
    public function it_shares_the_desktop_fallback_image_with_a_large_twitter_card(): void
    {
        $slug = $this->seedArticle('Pic');
        $id = (int)$this->fetchValue('SELECT id FROM articles WHERE slug = ?', [$slug]);
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 600, 375);
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/d.webp', 1200, 750);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 1200, 750);

        $head = $this->head("/article/$slug");

        $this->assertSame(self::BASE . '/uploads/d.jpg', $head->meta('property', 'og:image'));
        $this->assertSame('1200', $head->meta('property', 'og:image:width'));
        $this->assertSame('750', $head->meta('property', 'og:image:height'));
        $this->assertSame(self::BASE . '/uploads/d.jpg', $head->meta('name', 'twitter:image'));
        $this->assertSame('summary_large_image', $head->meta('name', 'twitter:card'));
    }

    #[Test]
    public function it_shares_no_image_and_never_the_placeholder_for_an_article_without_images(): void
    {
        $slug = $this->seedArticle('Bare');

        $head = $this->head("/article/$slug");

        $this->assertNull($head->meta('property', 'og:image'));
        $this->assertNull($head->meta('property', 'og:image:width'));
        $this->assertNull($head->meta('name', 'twitter:image'));
        $this->assertSame('summary', $head->meta('name', 'twitter:card'));
        $this->assertStringNotContainsString('placeholder.svg"', $head->raw('meta'));
    }

    #[Test]
    public function it_prints_exactly_one_json_ld_block_describing_the_article(): void
    {
        $slug = $this->seedArticle('Golden River', 'The river story.', '2024-05-06 07:08:09');
        $id = (int)$this->fetchValue('SELECT id FROM articles WHERE slug = ?', [$slug]);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 1200, 750);

        $head = $this->head("/article/$slug");

        $this->assertSame(1, $head->countJsonLd());
        $data = $head->decodeJsonLd();
        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('Article', $data['@type']);
        $this->assertSame('Golden River', $data['headline']);
        $this->assertSame('The river story.', $data['description']);
        $this->assertSame(self::BASE . "/article/$slug", $data['mainEntityOfPage']);
        $this->assertStringStartsWith('2024-05-06T07:08:09', $data['datePublished']);
        $this->assertSame(self::BASE . '/uploads/d.jpg', $data['image']);
    }

    #[Test]
    public function it_leaves_the_date_and_image_out_of_the_json_ld_when_the_article_has_neither(): void
    {
        $slug = $this->seedArticle('Bare', 'Short.', null);

        $data = $this->head("/article/$slug")->decodeJsonLd();

        $this->assertArrayNotHasKey('datePublished', $data);
        $this->assertArrayNotHasKey('image', $data);
    }

    #[Test]
    public function it_cannot_be_broken_out_of_the_json_ld_by_a_hostile_title(): void
    {
        $title = '</script><script>alert(1)</script>';
        $slug = $this->seedArticle($title, 'Short.');

        $response = $this->get("/article/$slug");

        $this->assertSame(200, $response->status);
        $this->assertStringNotContainsString('<script>alert(1)', $response->body);
        $this->assertStringNotContainsString('</script><script', $response->body);
        $head = new HeadReader($response->body);
        $this->assertSame(1, $head->countJsonLd());
        $this->assertSame($title, $head->decodeJsonLd()['headline']);
    }

    #[Test]
    public function it_escapes_a_hostile_article_title_in_the_title_and_attributes(): void
    {
        $slug = $this->seedArticle('a"><script>alert(1)</script>', 'b"><script>alert(2)</script>');

        $response = $this->get("/article/$slug");

        $this->assertStringNotContainsString('<script>alert', $response->body);
        $this->assertStringNotContainsString('"><script', $response->body);
        $head = new HeadReader($response->body);
        $this->assertSame('a"><script>alert(1)</script> - Blogy', $head->title());
        $this->assertSame('b"><script>alert(2)</script>', $head->meta('name', 'description'));
        $this->assertSame('a"><script>alert(1)</script> - Blogy', $head->meta('property', 'og:title'));
    }

    #[Test]
    public function it_prints_no_json_ld_on_the_home_and_category_pages(): void
    {
        $this->seedCategory(3);

        $this->assertSame(0, $this->head('/')->countJsonLd());
        $this->assertSame(0, $this->head('/category/web-dev')->countJsonLd());
    }

    #[Test]
    public function it_titles_the_404_page_and_keeps_it_out_of_the_index_without_a_canonical(): void
    {
        $response = $this->get('/nowhere');
        $head = new HeadReader($response->body);

        $this->assertSame(404, $response->status);
        $this->assertSame('Page not found - Blogy', $head->title());
        $this->assertSame('noindex,follow', $head->meta('name', 'robots'));
        $this->assertSame([], $head->links('canonical'));
    }

    #[Test]
    public function it_titles_a_missing_article_page_as_not_found_and_noindex(): void
    {
        $response = $this->get('/article/missing');
        $head = new HeadReader($response->body);

        $this->assertSame(404, $response->status);
        $this->assertSame('Page not found - Blogy', $head->title());
        $this->assertSame('noindex,follow', $head->meta('name', 'robots'));
    }

    #[Test]
    public function it_titles_the_405_page_and_keeps_it_out_of_the_index(): void
    {
        $response = $this->dispatch(new Request([], 'POST', '/'));
        $head = new HeadReader($response->body);

        $this->assertSame(405, $response->status);
        $this->assertSame('Method not allowed - Blogy', $head->title());
        $this->assertSame('noindex,follow', $head->meta('name', 'robots'));
        $this->assertSame([], $head->links('canonical'));
    }

    #[Test]
    public function it_titles_the_500_page_and_keeps_it_out_of_the_index(): void
    {
        putenv('APP_URL');

        $response = $this->get('/');
        $head = new HeadReader($response->body);

        $this->assertSame(500, $response->status);
        $this->assertSame('Server error - Blogy', $head->title());
        $this->assertSame('noindex,follow', $head->meta('name', 'robots'));
        $this->assertSame([], $head->links('canonical'));
    }

    #[Test]
    public function it_answers_404_from_the_router_for_the_static_robots_and_sitemap_paths(): void
    {
        foreach (['/robots.txt', '/sitemap.xml', '/sitemap-articles-1.xml', '/sitemap-categories-1.xml'] as $path) {
            $this->assertSame(404, $this->get($path)->status, "$path is served by nginx, not by PHP");
        }
    }

    #[Test]
    public function it_prints_one_title_one_description_and_one_canonical_per_page(): void
    {
        $this->seedCategory(3);

        foreach (['/', '/category/web-dev'] as $path) {
            $html = $this->get($path)->body;
            $this->assertSame(1, substr_count($html, '<title>'), "$path title");
            // Matches a description meta tag: '<meta name="description" content="x">' -> 1 match
            $this->assertSame(1, preg_match_all('/<meta[^>]+name="description"/', $html), "$path description");
            // Matches a canonical link tag: '<link rel="canonical" href="x">' -> 1 match
            $this->assertSame(1, preg_match_all('/<link[^>]+rel="canonical"/', $html), "$path canonical");
        }
    }

    /**
     * @param string $path
     * @param array<string, string> $query
     * @return HeadReader
     */
    private function head(string $path, array $query = []): HeadReader
    {
        $response = $this->get($path, $query);
        $this->assertSame(200, $response->status, "$path must answer 200");

        return new HeadReader($response->body);
    }

    /**
     * @param string $path
     * @param array<string, string> $query
     * @return Response
     */
    private function get(string $path, array $query = []): Response
    {
        return $this->dispatch(new Request($query, 'GET', $path));
    }

    private function dispatch(Request $request): Response
    {
        $container = $this->container();

        try {
            return $container->get(Router::class)->dispatch($request);
        } catch (Throwable $e) {
            return $container->get(ExceptionHandler::class)->toResponse($e);
        }
    }

    private function seedCategory(int $articles): void
    {
        $category = $this->insertCategory('Web Dev', 'web-dev');
        for ($i = 1; $i <= $articles; $i++) {
            $id = $this->insertArticle(sprintf('T-%02d', $i));
            $this->linkArticle($id, $category, sprintf('2024-01-01 00:%02d:00', $i), $i);
        }
    }

    private function seedArticle(string $title, string $announce = 'Announce', ?string $published = '2024-01-01 00:00:00'): string
    {
        $id = $this->insertArticleWith($title, $announce, 'Content', 0);
        if ($published !== null) {
            $category = $this->insertCategory('PHP' . $id, "php-$id");
            $this->linkArticle($id, $category, $published);
        }

        return $this->readArticleSlug($id);
    }
}

final class HeadReader
{
    private DOMXPath $xpath;

    public function __construct(private readonly string $html)
    {
        $document = new DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $this->xpath = new DOMXPath($document);
    }

    public function title(): string
    {
        $element = $this->query('//head/title')[0] ?? null;

        return $element === null ? '' : $element->textContent;
    }

    public function meta(string $attribute, string $key): ?string
    {
        $element = $this->query("//head/meta[@$attribute='$key']")[0] ?? null;

        return $element?->getAttribute('content');
    }

    /**
     * @param string $rel
     * @return list<string>
     */
    public function links(string $rel): array
    {
        return array_map(
            static fn(DOMElement $element): string => $element->getAttribute('href'),
            $this->query("//head/link[@rel='$rel']"),
        );
    }

    public function countJsonLd(): int
    {
        return substr_count($this->html, 'application/ld+json');
    }

    /**
     * @return array<string, mixed>
     */
    public function decodeJsonLd(): array
    {
        $element = $this->query("//script[@type='application/ld+json']")[0] ?? null;
        $json = $element === null ? '' : $element->textContent;

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function raw(string $tag): string
    {
        $text = '';
        foreach ($this->query("//head/$tag") as $element) {
            $text .= $element->ownerDocument?->saveHTML($element);
        }

        return $text;
    }

    /**
     * @param string $expression
     * @return list<DOMElement>
     */
    private function query(string $expression): array
    {
        $nodes = $this->xpath->query($expression);
        $elements = [];
        foreach ($nodes === false ? [] : $nodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }
}
