<?php

declare(strict_types=1);

namespace Tests\Controller;

use App\Controller\ArticleController;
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

final class ArticleControllerTest extends DatabaseTestCase
{
    private RecordingQueryLog $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->log = new RecordingQueryLog();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hostileSlugs(): array
    {
        return [
            'parent directory' => ['../'],
            'parent directory deep' => ['../../etc/passwd'],
            'encoded dots' => ['%2e%2e'],
            'encoded slash' => ['a%2fb'],
            'upper case' => ['Php'],
            'over long' => [str_repeat('a', 101)],
            'script' => ['<script>'],
            'sql quote' => ["a'b"],
            'double hyphen' => ['a--b'],
            'empty' => [''],
        ];
    }

    #[Test]
    #[DataProvider('hostileSlugs')]
    public function it_answers_404_without_a_query_for_a_hostile_slug(string $slug): void
    {
        $this->insertArticle('Known');

        $response = $this->get($slug);

        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('Page not found', $response->body);
        $this->assertCount(0, $this->log->entries());
    }

    #[Test]
    public function it_answers_404_for_the_old_id_url(): void
    {
        $id = $this->insertArticle('Known');

        $response = $this->dispatch(new Request(['id' => (string)$id], 'GET', '/article'));

        $this->assertSame(404, $response->status);
        $this->assertCount(0, $this->log->entries());
    }

    #[Test]
    public function it_answers_404_for_the_bare_article_path_with_a_trailing_slash(): void
    {
        $this->assertSame(404, $this->dispatch(new Request([], 'GET', '/article/'))->status);
    }

    #[Test]
    public function it_answers_404_in_the_error_layout_for_a_missing_article(): void
    {
        $response = $this->get('no-such-article');

        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('Page not found', $response->body);
        $this->assertStringContainsString('<header', $response->body);
        $this->assertCount(1, $this->log->entries());
    }

    #[Test]
    public function it_throws_not_found_for_a_missing_article_after_one_query(): void
    {
        try {
            $this->dispatchRaw(new Request([], 'GET', '/article/no-such-article'));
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

        $container->get(ArticleController::class)->__invoke(new Request([], 'GET', '/article'));
    }

    #[Test]
    public function it_answers_404_for_a_100_character_slug_that_does_not_exist(): void
    {
        $this->assertSame(404, $this->get(str_repeat('a', 100))->status);
    }

    #[Test]
    public function it_answers_405_for_post(): void
    {
        $slug = $this->seedArticle('Known');

        $response = $this->dispatch(new Request([], 'POST', "/article/$slug"));

        $this->assertSame(405, $response->status);
    }

    #[Test]
    public function it_shows_the_article_with_four_queries(): void
    {
        $slug = $this->seedArticle('Golden River', published: '2019-07-19 10:00:00', views: 41, categories: [['PHP', 'php']]);

        $response = $this->get($slug);

        $this->assertSame(200, $response->status);
        $this->assertStringStartsWith('text/html', $response->headers['Content-Type']);
        $this->assertStringContainsString('Golden River</h1>', $response->body);
        $this->assertStringContainsString('July 19, 2019', $response->body);
        $this->assertStringContainsString('41', $response->body);
        $this->assertCount(4, $this->log->entries());
    }

    #[Test]
    public function it_shows_the_view_count_before_this_request_and_counts_it_afterwards(): void
    {
        $slug = $this->seedArticle('Counter', views: 41);

        $first = $this->get($slug)->body;
        $second = $this->get($slug)->body;

        $this->assertStringContainsString('41', $first);
        $this->assertStringContainsString('42', $second);
        $this->assertSame(43, (int)$this->fetchValue('SELECT views FROM articles WHERE slug = ?', [$slug]));
    }

    #[Test]
    public function it_serves_head_with_200_and_leaves_the_views_unchanged(): void
    {
        $slug = $this->seedArticle('Head', views: 5);

        $response = $this->dispatch(new Request([], 'HEAD', "/article/$slug"));

        $this->assertSame(200, $response->status);
        $this->assertSame(5, (int)$this->fetchValue('SELECT views FROM articles WHERE slug = ?', [$slug]));
    }

    #[Test]
    public function it_answers_404_for_head_on_a_missing_slug(): void
    {
        $response = $this->dispatch(new Request([], 'HEAD', '/article/no-such-article'));

        $this->assertSame(404, $response->status);
    }

    #[Test]
    public function it_renders_the_hero_with_the_cover_width_and_height(): void
    {
        $slug = $this->seedArticle('Sized', categories: [['PHP', 'php']]);
        $id = (int)$this->fetchValue('SELECT id FROM articles WHERE slug = ?', [$slug]);
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 600, 375);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 1200, 750);

        $body = $this->get($slug)->body;

        // Matches the hero image with its own size: <img class="article__image" src="/uploads/d.jpg" width="1200" height="750"> -> match
        $this->assertMatchesRegularExpression('/<img[^>]*article__image[^>]*width="\d+"[^>]*height="\d+"/', $body);
    }

    #[Test]
    public function it_links_every_category_of_the_article(): void
    {
        $slug = $this->seedArticle('Cats', categories: [['Web Dev', 'web-dev'], ['Travel', 'travel']]);

        $body = $this->get($slug)->body;

        $this->assertStringContainsString('href="/category/web-dev"', $body);
        $this->assertStringContainsString('href="/category/travel"', $body);
        $this->assertStringContainsString('Web Dev', $body);
        $this->assertStringContainsString('Travel', $body);
    }

    #[Test]
    public function it_renders_the_announce_and_one_paragraph_per_content_paragraph(): void
    {
        $slug = $this->seedArticle('Text', announce: 'The announce line', content: "First part\n\nSecond part\n\n\n\nThird part");

        $body = $this->get($slug)->body;

        $this->assertStringContainsString('The announce line', $body);
        // Matches a paragraph holding only the given text, attributes allowed: <p class="x">First part</p> -> match
        foreach (['First part', 'Second part', 'Third part'] as $text) {
            $this->assertMatchesRegularExpression("/<p[^>]*>\\s*$text\\s*<\\/p>/", $body);
        }
        $this->assertSame(0, preg_match('/<p[^>]*>\\s*<\\/p>/', $body), 'no empty paragraph');
    }

    #[Test]
    public function it_escapes_a_hostile_title_announce_and_content(): void
    {
        $slug = $this->seedArticle(
            '<script>alert(1)</script>T',
            announce: '<script>alert(2)</script>',
            content: "<script>alert(3)</script>\n\n<script>alert(4)</script>",
        );

        $body = $this->get($slug)->body;

        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringContainsString('&lt;script&gt;alert(1)', $body);
        $this->assertStringContainsString('&lt;script&gt;alert(2)', $body);
        $this->assertStringContainsString('&lt;script&gt;alert(3)', $body);
        $this->assertStringContainsString('&lt;script&gt;alert(4)', $body);
    }

    #[Test]
    public function it_escapes_a_hostile_category_name(): void
    {
        $slug = $this->seedArticle('Cat', categories: [['<script>x</script>', 'evil']]);

        $body = $this->get($slug)->body;

        $this->assertStringNotContainsString('<script>', $body);
    }

    #[Test]
    public function it_renders_four_similar_cards_linking_to_their_article_by_slug_with_only_the_fourth_spare(): void
    {
        $slug = $this->seedArticle('Main', categories: [['PHP', 'php']]);
        $category = (int)$this->fetchValue("SELECT id FROM categories WHERE slug = 'php'");
        $similarSlugs = [];
        for ($i = 1; $i <= 5; $i++) {
            $id = $this->insertArticle("Sim $i");
            $this->linkArticle($id, $category, "2024-02-0$i 00:00:00");
            $similarSlugs[$i] = $this->readArticleSlug($id);
        }

        $body = $this->get($slug)->body;

        $this->assertStringContainsString('similar', $body);
        $this->assertSame(4, substr_count($body, 'class="article-card '));
        foreach ([5, 4, 3, 2] as $i) {
            $this->assertStringContainsString('href="/article/' . $similarSlugs[$i] . '"', $body);
        }
        $this->assertStringNotContainsString('href="/article/' . $similarSlugs[1] . '"', $body);
        $this->assertStringNotContainsString('href="/article/' . $slug . '"', $body, 'the article never links to itself');
        $this->assertSame(1, substr_count($body, 'article-grid__item--spare'));
        // Matches the opening tag of a card: '<article class="article-card article-grid__item">' -> the whole tag
        preg_match_all('/<article[^>]*class="[^"]*article-card[^"]*"[^>]*>/', $body, $cards);
        $this->assertCount(4, $cards[0]);
        $this->assertStringNotContainsString('--spare', $cards[0][0] . $cards[0][1] . $cards[0][2]);
        $this->assertStringContainsString('article-grid__item--spare', $cards[0][3]);
    }

    #[Test]
    public function it_renders_three_similar_cards_without_a_spare_when_only_three_exist(): void
    {
        $slug = $this->seedArticle('Main', categories: [['PHP', 'php']]);
        $category = (int)$this->fetchValue("SELECT id FROM categories WHERE slug = 'php'");
        for ($i = 1; $i <= 3; $i++) {
            $this->linkArticle($this->insertArticle("Sim $i"), $category, "2024-02-0$i 00:00:00");
        }

        $body = $this->get($slug)->body;

        $this->assertSame(3, substr_count($body, 'class="article-card '));
        $this->assertStringNotContainsString('article-grid__item--spare', $body);
    }

    #[Test]
    public function it_renders_no_similar_block_when_there_is_none(): void
    {
        $slug = $this->seedArticle('Alone', categories: [['PHP', 'php']]);

        $body = $this->get($slug)->body;

        $this->assertStringNotContainsString('similar', $body);
        $this->assertSame(0, substr_count($body, 'class="article-card '));
    }

    #[Test]
    public function it_renders_the_placeholder_image_for_an_article_without_images(): void
    {
        $slug = $this->seedArticle('Bare', categories: [['PHP', 'php']]);

        $body = $this->get($slug)->body;

        // Matches the placeholder image with its size: <img src="/images/placeholder.svg" width="1200" height="750"> -> match
        $this->assertMatchesRegularExpression('/<img[^>]*src="\/images\/placeholder\.svg"[^>]*width="1200"[^>]*height="750"/', $body);
    }

    #[Test]
    public function it_renders_the_hero_image_without_lazy_loading(): void
    {
        $slug = $this->seedArticle('Pic', categories: [['PHP', 'php']]);
        $id = (int)$this->fetchValue('SELECT id FROM articles WHERE slug = ?', [$slug]);
        $this->insertArticleImage($id, 'mobile.modern', '/uploads/m.webp', 600, 375);
        $this->insertArticleImage($id, 'mobile.fallback', '/uploads/m.jpg', 600, 375);
        $this->insertArticleImage($id, 'desktop.modern', '/uploads/d.webp', 1200, 750);
        $this->insertArticleImage($id, 'desktop.fallback', '/uploads/d.jpg', 1200, 750);

        $body = $this->get($slug)->body;

        $this->assertStringContainsString('/uploads/d.jpg', $body);
        $this->assertStringNotContainsString('loading="lazy"', $body);
    }

    #[Test]
    public function it_renders_the_placeholder_hero_without_lazy_loading(): void
    {
        $slug = $this->seedArticle('Bare', categories: [['PHP', 'php']]);

        $this->assertStringNotContainsString('loading="lazy"', $this->get($slug)->body);
    }

    #[Test]
    public function it_renders_no_inline_styles(): void
    {
        $slug = $this->seedArticle('Plain', categories: [['PHP', 'php']]);

        $this->assertStringNotContainsString(' style=', $this->get($slug)->body);
    }

    /**
     * @param list<array{string, string}> $categories name and slug
     */
    private function seedArticle(
        string $title,
        string $announce = 'Announce',
        string $content = 'Content',
        int $views = 0,
        string $published = '2024-01-01 00:00:00',
        array $categories = [],
    ): string {
        $id = $this->insertArticleWith($title, $announce, $content, $views);
        foreach ($categories as [$name, $categorySlug]) {
            $existing = $this->fetchValue('SELECT id FROM categories WHERE slug = ?', [$categorySlug]);
            $categoryId = $existing === false ? $this->insertCategory($name, $categorySlug) : (int)$existing;
            $this->linkArticle($id, $categoryId, $published);
        }

        return $this->readArticleSlug($id);
    }

    private function get(string $slug): Response
    {
        return $this->dispatch(new Request([], 'GET', "/article/$slug"));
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
}
