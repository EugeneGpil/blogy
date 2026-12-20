<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class FrontControllerTest extends DatabaseTestCase
{
    private string $wrapper = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->wrapper = sys_get_temp_dir() . '/blogy_front_' . getmypid() . '_' . bin2hex(random_bytes(3)) . '.php';
        $script = <<<'PHP'
        <?php
        $_SERVER['REQUEST_METHOD'] = $argv[1];
        $_SERVER['REQUEST_URI'] = $argv[2];
        parse_str((string)parse_url($argv[2], PHP_URL_QUERY), $_GET);
        ini_set('error_log', __FILE__ . '.log');
        register_shutdown_function(static function (): void {
            $status = http_response_code();
            fwrite(STDERR, (string)json_encode(['status' => $status === false ? 200 : $status]));
        });
        require $argv[3] . '/public/index.php';
        PHP;
        file_put_contents($this->wrapper, $script);
    }

    protected function tearDown(): void
    {
        foreach ([$this->wrapper, $this->wrapper . '.log'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function it_answers_404_for_an_unknown_path(): void
    {
        [$status, $body] = $this->request('GET', '/nope');

        $this->assertSame(404, $status);
        $this->assertStringContainsString('Page not found', $body);
        $this->assertStringContainsString('<header', $body, 'the 404 page uses the layout');
    }

    #[Test]
    public function it_serves_the_home_page_inside_the_layout(): void
    {
        [$status, $body] = $this->request('GET', '/');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<header', $body);
        $this->assertStringContainsString('<main', $body);
        $this->assertStringContainsString('<footer', $body);
        $this->assertStringContainsString('Blogy', $body);
        $this->assertStringContainsString('href="/css/app.css?v=', $body);
        $this->assertStringContainsString('Copyright', $body);
        $this->assertStringContainsString(date('Y'), $body);
        $this->assertStringNotContainsString('style=', $body);
    }

    #[Test]
    public function it_answers_405_for_post(): void
    {
        [$status, $body] = $this->request('POST', '/');

        $this->assertSame(405, $status);
        $this->assertStringContainsString('Method not allowed', $body);
        $this->assertStringContainsString('<header', $body);
    }

    #[Test]
    public function it_answers_404_for_the_category_paths_without_a_valid_slug(): void
    {
        foreach (['/category/', '/category', '/category?id=1', '/category/Travel', '/category/a_b'] as $uri) {
            [$status] = $this->request('GET', $uri);

            $this->assertSame(404, $status, $uri);
        }
    }

    #[Test]
    public function it_answers_404_in_the_layout_for_an_unknown_article_slug(): void
    {
        [$status, $body] = $this->request('GET', '/article/unknown-slug');

        $this->assertSame(404, $status);
        $this->assertStringContainsString('Page not found', $body);
        $this->assertStringContainsString('<header', $body);
    }

    #[Test]
    public function it_answers_404_in_the_layout_for_an_unknown_category_slug(): void
    {
        [$status, $body] = $this->request('GET', '/category/unknown-slug');

        $this->assertSame(404, $status);
        $this->assertStringContainsString('Page not found', $body);
        $this->assertStringContainsString('<header', $body);
    }

    #[Test]
    public function it_answers_404_for_head_on_an_unknown_article_and_counts_no_view(): void
    {
        $id = $this->insertArticleWith('Known', 'a', 'c', 5);

        [$status] = $this->request('HEAD', '/article/unknown-slug');

        $this->assertSame(404, $status);
        $this->assertSame(5, (int)$this->fetchValue('SELECT views FROM articles WHERE id = ?', [$id]));
    }

    #[Test]
    public function it_counts_no_view_for_a_get_on_an_unknown_article(): void
    {
        $id = $this->insertArticleWith('Known', 'a', 'c', 5);

        [$status] = $this->request('GET', '/article/unknown-slug');

        $this->assertSame(404, $status);
        $this->assertSame(5, (int)$this->fetchValue('SELECT views FROM articles WHERE id = ?', [$id]));
    }

    #[Test]
    public function it_answers_500_in_the_layout_and_logs_when_the_database_is_unreachable(): void
    {
        foreach (['/', '/article/any-slug', '/category/any-slug'] as $uri) {
            [$status, $body] = $this->request('GET', $uri, '0', 'blogy_no_such_database');

            $this->assertSame(500, $status, $uri);
            $this->assertStringContainsString('Server error', $body, $uri);
            $this->assertStringNotContainsString('blogy_no_such_database', $body, $uri);
            $this->assertStringNotContainsString('PDOException', $body, $uri);
            $this->assertStringContainsString('blogy_no_such_database', (string)file_get_contents($this->wrapper . '.log'), $uri);
        }
    }

    #[Test]
    public function it_shows_no_stack_trace_on_a_500_even_with_debug(): void
    {
        [$status, $body] = $this->request('GET', '/', '1', 'blogy_no_such_database');

        $this->assertSame(500, $status);
        $this->assertStringNotContainsString('Stack trace', $body);
        $this->assertStringNotContainsString('#0 /', $body);
    }

    #[Test]
    public function it_answers_404_for_the_article_paths_without_a_valid_slug(): void
    {
        foreach (['/article/Bad_Slug', '/article', '/article/', '/article?id=3'] as $uri) {
            [$status] = $this->request('GET', $uri);

            $this->assertSame(404, $status, $uri);
        }
    }

    #[Test]
    public function it_answers_405_for_post_to_a_known_article(): void
    {
        $slug = $this->readArticleSlug($this->insertArticle('Known'));

        [$status] = $this->request('POST', "/article/$slug");

        $this->assertSame(405, $status);
    }

    #[Test]
    public function it_serves_a_known_article_with_200_and_counts_one_view(): void
    {
        $id = $this->insertArticleWith('Golden River', 'a', 'c', 5);

        [$status, $body] = $this->request('GET', '/article/' . $this->readArticleSlug($id));

        $this->assertSame(200, $status);
        $this->assertStringContainsString('Golden River', $body);
        $this->assertSame(6, (int)$this->fetchValue('SELECT views FROM articles WHERE id = ?', [$id]));
    }

    #[Test]
    public function it_serves_a_category_page_by_slug(): void
    {
        $category = $this->insertCategory('Travel', 'travel');
        $this->linkArticle($this->insertArticle('Trip report'), $category, '2024-01-01 00:00:00');

        [$status, $body] = $this->request('GET', '/category/travel?sort=views&order=asc');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('Trip report', $body);
        $this->assertStringContainsString('href="/category/travel?sort=date&amp;order=desc"', $body);
    }

    #[Test]
    public function it_answers_404_for_a_valid_slug_without_a_category(): void
    {
        [$status, $body] = $this->request('GET', '/category/nonexistent-slug');

        $this->assertSame(404, $status);
        $this->assertStringContainsString('Page not found', $body);
    }

    #[Test]
    public function it_answers_405_for_post_to_a_category_slug(): void
    {
        [$status] = $this->request('POST', '/category/travel');

        $this->assertSame(405, $status);
    }

    #[Test]
    public function it_treats_head_like_get(): void
    {
        [$status] = $this->request('HEAD', '/');

        $this->assertSame(200, $status);
    }

    #[Test]
    public function it_answers_405_for_every_other_method_on_a_known_path(): void
    {
        foreach (['PUT', 'DELETE', 'PATCH', 'OPTIONS'] as $method) {
            [$status] = $this->request($method, '/');

            $this->assertSame(405, $status, $method);
        }
    }

    #[Test]
    public function it_answers_404_for_a_malformed_request_uri(): void
    {
        foreach (['/:80', '///x', '//'] as $uri) {
            [$status] = $this->request('GET', $uri);

            $this->assertSame(404, $status, $uri);
        }
    }

    #[Test]
    public function it_serves_the_home_page_whatever_the_query_string_holds(): void
    {
        [$status, $body] = $this->request('GET', '/?id[]=1&page=1%0A&x=%00');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('Blogy', $body);
    }

    /**
     * @param string $method
     * @param string $uri
     * @param string $debug
     * @param string|null $database
     * @return array{0: int, 1: string}
     */
    private function request(string $method, string $uri, string $debug = '0', ?string $database = null): array
    {
        $env = array_map('strval', getenv());
        $env['APP_DEBUG'] = $debug;
        $env['DB_DATABASE'] = $database ?? $this->databaseName();
        $root = $this->getPaths()->getRoot();
        $process = proc_open([PHP_BINARY, $this->wrapper, $method, $uri, $root], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
        $this->assertIsResource($process);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $meta = json_decode($stderr, true);
        $this->assertIsArray($meta, "front controller wrote unexpected stderr: $stderr");

        return [$meta['status'], $stdout];
    }
}
