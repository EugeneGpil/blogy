<?php

declare(strict_types=1);

namespace Tests\Ship\Http;

use App\Controller\ArticleController;
use App\Ship\Http\Controller;
use App\Ship\Http\ErrorPages;
use App\Ship\Http\NotFoundException;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\Http\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class ArticleRouteTest extends ServiceTestCase
{
    /** @var list<string> */
    private array $resolved = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolved = [];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function missingPaths(): array
    {
        return [
            'no slug' => ['/article'],
            'trailing slash' => ['/article/'],
            'upper case' => ['/article/Php'],
            'double hyphen' => ['/article/a--b'],
            'two segments' => ['/article/a/b'],
            'trailing slash after slug' => ['/article/php-8/'],
            'underscore' => ['/article/a_b'],
            'leading hyphen' => ['/article/-a'],
            'trailing hyphen' => ['/article/a-'],
            'dot' => ['/article/a.b'],
            'parent directory' => ['/article/../x'],
            'encoded dots' => ['/article/%2e%2e'],
            'encoded letter' => ['/article/ph%70'],
            'encoded null byte' => ['/article/%00'],
            'slug of 101 characters' => ['/article/' . str_repeat('a', 101)],
            'old id url' => ['/article?id=3'],
        ];
    }

    #[Test]
    #[DataProvider('missingPaths')]
    public function it_throws_not_found_without_building_a_controller(string $path): void
    {
        try {
            $this->router()->dispatch(new Request(['id' => '3'], 'GET', $path));
            $this->fail('NotFoundException expected');
        } catch (NotFoundException) {
            $this->assertSame([], $this->resolved);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validSlugs(): array
    {
        return [
            'digits' => ['php-8'],
            'single character' => ['a'],
            'exactly 100 characters' => [str_repeat('a', 100)],
        ];
    }

    #[Test]
    #[DataProvider('validSlugs')]
    public function it_hands_the_slug_to_the_article_controller(string $slug): void
    {
        $response = $this->router()->dispatch(new Request([], 'GET', "/article/$slug"));

        $this->assertSame(200, $response->status);
        $this->assertSame("article:$slug", $response->body);
        $this->assertSame([ArticleController::class], $this->resolved);
    }

    #[Test]
    public function it_serves_head_like_get(): void
    {
        $response = $this->router()->dispatch(new Request([], 'HEAD', '/article/php-8'));

        $this->assertSame(200, $response->status);
    }

    #[Test]
    public function it_answers_405_for_post(): void
    {
        $response = $this->router()->dispatch(new Request([], 'POST', '/article/x'));

        $this->assertSame(405, $response->status);
        $this->assertSame([], $this->resolved);
    }

    private function router(): Router
    {
        $routes = require $this->getPaths()->resolvePath('config/routes.php');

        return new Router(
            $routes,
            function (string $class): Controller {
                $this->resolved[] = $class;

                return new ArticleSlugEchoController();
            },
            $this->getService(ErrorPages::class),
        );
    }
}

final class ArticleSlugEchoController implements Controller
{
    public function __invoke(Request $request): Response
    {
        return Response::text(200, 'article:' . $request->getSlug());
    }
}
