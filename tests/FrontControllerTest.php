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
        if (is_file($this->wrapper)) {
            unlink($this->wrapper);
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
     * @return array{0: int, 1: string}
     */
    private function request(string $method, string $uri, string $debug = '0'): array
    {
        $env = array_map('strval', getenv());
        $env['APP_DEBUG'] = $debug;
        $env['DB_DATABASE'] = $this->databaseName();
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
