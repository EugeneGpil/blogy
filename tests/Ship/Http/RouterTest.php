<?php

declare(strict_types=1);

namespace Tests\Ship\Http;

use App\Ship\Http\Controller;
use App\Ship\Http\ErrorPages;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\Http\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\ServiceTestCase;

final class RouterTest extends ServiceTestCase
{
    /** @var list<string> */
    private array $resolved = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolved = [];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unknownPaths(): array
    {
        return [
            'unknown' => ['/nope'],
            'category without a slug' => ['/category'],
            'category with a trailing slash' => ['/category/'],
            'category with an empty segment' => ['/category//'],
            'category with an empty segment and a rest' => ['/category//x'],
            'upper case slug' => ['/category/Travel'],
            'underscore slug' => ['/category/a_b'],
            'leading hyphen slug' => ['/category/-a'],
            'trailing hyphen slug' => ['/category/a-'],
            'double hyphen slug' => ['/category/a--b'],
            'two segments' => ['/category/x/y'],
            'slug with a trailing slash' => ['/category/travel/'],
            'percent-encoded letter' => ['/category/tra%76el'],
            'encoded null byte' => ['/category/%00'],
            'dot slug' => ['/category/a.b'],
            'slug of 101 characters' => ['/category/' . str_repeat('a', 101)],
            'upper case' => ['/CATEGORY'],
            'front controller name' => ['/index.php'],
            'empty' => [''],
        ];
    }

    /**
     * @return list<array{0: string}>
     */
    public static function otherMethods(): array
    {
        return [['POST'], ['PUT'], ['DELETE'], ['PATCH'], ['OPTIONS']];
    }

    #[Test]
    #[DataProvider('unknownPaths')]
    public function it_answers_404_for_an_unknown_path(string $path): void
    {
        $response = $this->router()->dispatch(new Request([], 'GET', $path));

        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('Page not found', $response->body);
        $this->assertStringContainsString('<header', $response->body, 'the 404 page uses the layout');
        $this->assertStringStartsWith('text/html', $response->headers['Content-Type']);
        $this->assertSame([], $this->resolved, 'no controller is built for an unknown path');
    }

    #[Test]
    #[DataProvider('otherMethods')]
    public function it_answers_404_for_an_unknown_path_with_any_method(string $method): void
    {
        $response = $this->router()->dispatch(new Request([], $method, '/nope'));

        $this->assertSame(404, $response->status);
    }

    #[Test]
    public function it_returns_the_controller_response_for_get(): void
    {
        $response = $this->router()->dispatch(new Request([], 'GET', '/category/travel?sort=views'));

        $this->assertSame(200, $response->status);
        $this->assertSame('category:travel', $response->body);
        $this->assertSame([CategoryFixtureController::class], $this->resolved);
    }

    #[Test]
    public function it_answers_404_for_the_old_id_url_without_building_a_controller(): void
    {
        $response = $this->router()->dispatch(new Request(['id' => '1'], 'GET', '/category?id=1'));

        $this->assertSame(404, $response->status);
        $this->assertSame([], $this->resolved);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validSlugs(): array
    {
        return [
            'one word' => ['travel'],
            'with hyphen' => ['web-dev'],
            'digits' => ['php-8'],
            'single character' => ['a'],
            'only digits' => ['123'],
            'exactly 100 characters' => [str_repeat('a', 100)],
        ];
    }

    #[Test]
    #[DataProvider('validSlugs')]
    public function it_hands_a_valid_slug_to_the_controller(string $slug): void
    {
        $response = $this->router()->dispatch(new Request([], 'GET', "/category/$slug"));

        $this->assertSame(200, $response->status);
        $this->assertSame("category:$slug", $response->body);
    }

    #[Test]
    public function it_answers_405_for_a_slug_path_with_another_method(): void
    {
        $response = $this->router()->dispatch(new Request([], 'POST', '/category/travel'));

        $this->assertSame(405, $response->status);
        $this->assertSame('GET, HEAD', $response->headers['Allow']);
        $this->assertSame([], $this->resolved);
    }

    #[Test]
    public function it_answers_404_before_405_for_a_bad_slug_with_another_method(): void
    {
        $response = $this->router()->dispatch(new Request([], 'POST', '/category/Travel'));

        $this->assertSame(404, $response->status);
    }

    #[Test]
    public function it_treats_head_like_get(): void
    {
        $response = $this->router()->dispatch(new Request([], 'HEAD', '/category/travel'));

        $this->assertSame(200, $response->status);
        $this->assertSame('category:travel', $response->body);
    }

    #[Test]
    public function it_answers_head_for_an_unknown_path_with_404(): void
    {
        $this->assertSame(404, $this->router()->dispatch(new Request([], 'HEAD', '/nope'))->status);
    }

    #[Test]
    public function it_resolves_the_controller_once_per_dispatch(): void
    {
        $this->router()->dispatch(new Request([], 'GET', '/'));

        $this->assertSame([HomeFixtureController::class], $this->resolved);
    }

    #[Test]
    #[DataProvider('otherMethods')]
    public function it_answers_405_for_a_known_path_with_another_method(string $method): void
    {
        $response = $this->router()->dispatch(new Request([], $method, '/'));

        $this->assertSame(405, $response->status);
        $this->assertSame('GET, HEAD', $response->headers['Allow']);
        $this->assertStringContainsString('Method not allowed', $response->body);
        $this->assertStringContainsString('<header', $response->body, 'the 405 page uses the layout');
        $this->assertSame([], $this->resolved, 'the controller must not be built on a 405');
    }

    #[Test]
    public function it_lets_a_controller_exception_propagate(): void
    {
        $router = new Router(
            ['/boom' => ThrowingFixtureController::class],
            static fn(string $class): Controller => new ThrowingFixtureController(),
            $this->getService(ErrorPages::class),
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('boom');
        $router->dispatch(new Request([], 'GET', '/boom'));
    }

    private function router(): Router
    {
        return new Router(
            ['/' => HomeFixtureController::class, '/category/{slug}' => CategoryFixtureController::class],
            function (string $class): Controller {
                $this->resolved[] = $class;

                return new $class();
            },
            $this->getService(ErrorPages::class),
        );
    }
}

final class HomeFixtureController implements Controller
{
    public function __invoke(Request $request): Response
    {
        return Response::text(200, 'home');
    }
}

final class CategoryFixtureController implements Controller
{
    public function __invoke(Request $request): Response
    {
        return Response::text(200, 'category:' . $request->getSlug());
    }
}

final class ThrowingFixtureController implements Controller
{
    public function __invoke(Request $request): Response
    {
        throw new RuntimeException('boom');
    }
}
