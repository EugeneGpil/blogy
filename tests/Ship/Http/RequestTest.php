<?php

declare(strict_types=1);

namespace Tests\Ship\Http;

use App\Ship\Http\NotFoundException;
use App\Ship\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $savedGet = [];
    /** @var array<string, mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        $this->savedGet = $_GET;
        $this->savedServer = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_GET = $this->savedGet;
        $_SERVER = $this->savedServer;
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function validPositiveInts(): array
    {
        return [
            'plain' => ['3', 3],
            'leading zeros' => ['007', 7],
            'one' => ['1', 1],
            'huge number clamps' => ['99999999999999999999', PHP_INT_MAX],
            'int max' => ['9223372036854775807', PHP_INT_MAX],
            'int max plus one clamps' => ['9223372036854775808', PHP_INT_MAX],
        ];
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidPositiveInts(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-1'],
            'letters' => ['abc'],
            'decimal' => ['1.5'],
            'leading space' => [' 3'],
            'trailing space' => ['3 '],
            'plus sign' => ['+3'],
            'exponent' => ['1e3'],
            'empty' => [''],
            'hex' => ['0x1'],
            'trailing newline' => ["1\n"],
            'array value' => [['1']],
        ];
    }

    #[Test]
    #[DataProvider('validPositiveInts')]
    public function it_reads_a_positive_int(string $raw, int $expected): void
    {
        $request = new Request(['id' => $raw], 'GET', '/');

        $this->assertSame($expected, $request->getPositiveInt('id'));
    }

    #[Test]
    #[DataProvider('invalidPositiveInts')]
    public function it_returns_null_for_an_invalid_positive_int(mixed $raw): void
    {
        $request = new Request(['id' => $raw], 'GET', '/');

        $this->assertNull($request->getPositiveInt('id'));
    }

    #[Test]
    public function it_returns_null_for_a_missing_positive_int(): void
    {
        $this->assertNull((new Request([], 'GET', '/'))->getPositiveInt('id'));
    }

    #[Test]
    #[DataProvider('validPositiveInts')]
    public function it_reads_a_valid_page_number(string $raw, int $expected): void
    {
        $request = new Request(['page' => $raw], 'GET', '/');

        $this->assertSame($expected, $request->getPageNumber());
    }

    #[Test]
    #[DataProvider('invalidPositiveInts')]
    public function it_falls_back_to_page_one_for_an_invalid_page(mixed $raw): void
    {
        $request = new Request(['page' => $raw], 'GET', '/');

        $this->assertSame(1, $request->getPageNumber());
    }

    #[Test]
    public function it_falls_back_to_page_one_when_the_page_is_missing(): void
    {
        $this->assertSame(1, (new Request([], 'GET', '/'))->getPageNumber());
    }

    #[Test]
    public function it_reads_a_page_number_under_a_custom_name(): void
    {
        $request = new Request(['p' => '4', 'page' => '9'], 'GET', '/');

        $this->assertSame(4, $request->getPageNumber('p'));
    }

    /**
     * @return array<string, array{0: mixed, 1: ?string}>
     */
    public static function rawStrings(): array
    {
        return [
            'plain' => ['views', 'views'],
            'empty stays empty' => ['', ''],
            'no trimming' => [' views ', ' views '],
            'array is rejected' => [['a'], null],
            'nested array is rejected' => [[['a']], null],
        ];
    }

    #[Test]
    #[DataProvider('rawStrings')]
    public function it_reads_a_raw_string(mixed $raw, ?string $expected): void
    {
        $request = new Request(['sort' => $raw], 'GET', '/');

        $this->assertSame($expected, $request->getString('sort'));
    }

    #[Test]
    public function it_returns_null_for_a_missing_string(): void
    {
        $this->assertNull((new Request([], 'GET', '/'))->getString('sort'));
    }

    #[Test]
    public function it_returns_the_digits_of_a_numeric_string_untouched(): void
    {
        $this->assertSame('007', (new Request(['id' => '007'], 'GET', '/'))->getString('id'));
    }

    #[Test]
    public function it_returns_the_method_it_was_given(): void
    {
        $this->assertSame('HEAD', (new Request([], 'HEAD', '/'))->getMethod());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function methodsAndHeadness(): array
    {
        return [
            'head' => ['HEAD', true],
            'get' => ['GET', false],
            'post' => ['POST', false],
        ];
    }

    #[Test]
    #[DataProvider('methodsAndHeadness')]
    public function it_tells_a_head_request_from_the_others(string $method, bool $expected): void
    {
        $this->assertSame($expected, (new Request([], $method, '/'))->isHead());
    }

    #[Test]
    public function it_has_no_slug_until_one_is_set(): void
    {
        $this->assertNull((new Request([], 'GET', '/category/travel'))->getSlug());
    }

    #[Test]
    public function it_returns_the_required_slug_when_one_is_set(): void
    {
        $request = (new Request([], 'GET', '/category/travel'))->withSlug('travel');

        $this->assertSame('travel', $request->getRequiredSlug());
    }

    #[Test]
    public function it_throws_not_found_for_a_required_slug_when_none_is_set(): void
    {
        $this->expectException(NotFoundException::class);

        (new Request([], 'GET', '/category/travel'))->getRequiredSlug();
    }

    #[Test]
    public function it_returns_a_new_request_with_the_slug_and_leaves_the_original_unchanged(): void
    {
        $original = new Request(['sort' => 'views'], 'HEAD', '/category/travel?sort=views');

        $withSlug = $original->withSlug('travel');

        $this->assertNotSame($original, $withSlug);
        $this->assertNull($original->getSlug());
        $this->assertSame('travel', $withSlug->getSlug());
        $this->assertSame('HEAD', $withSlug->getMethod());
        $this->assertSame('/category/travel', $withSlug->getPath());
        $this->assertSame('views', $withSlug->getString('sort'));
    }

    #[Test]
    public function it_replaces_the_slug_on_a_second_call(): void
    {
        $request = (new Request([], 'GET', '/'))->withSlug('a')->withSlug('b');

        $this->assertSame('b', $request->getSlug());
    }

    #[Test]
    public function it_has_no_slug_when_built_from_globals(): void
    {
        $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/category/travel';

        $this->assertNull(Request::fromGlobals()->getSlug());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function uris(): array
    {
        return [
            'root' => ['/', '/'],
            'path with query' => ['/category?id=3&sort=views', '/category'],
            'trailing slash stays' => ['/category/', '/category/'],
            'nothing decoded' => ['/a%20b?x=1', '/a%20b'],
            'upper case stays' => ['/CATEGORY', '/CATEGORY'],
            'fragment dropped' => ['/article?id=1#top', '/article'],
            'question mark inside the query' => ['/category?next=/a?b=1', '/category'],
            'encoded slash stays' => ['/a%2Fb', '/a%2Fb'],
            'malformed port' => ['/:80', ''],
            'triple slash' => ['///x', ''],
        ];
    }

    #[Test]
    #[DataProvider('uris')]
    public function it_extracts_the_path_without_the_query_string(string $uri, string $expected): void
    {
        $this->assertSame($expected, (new Request([], 'GET', $uri))->getPath());
    }

    #[Test]
    public function it_builds_from_globals(): void
    {
        $_GET = ['id' => '5'];
        $_SERVER['REQUEST_METHOD'] = 'post';
        $_SERVER['REQUEST_URI'] = '/article?id=5';

        $request = Request::fromGlobals();

        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/article', $request->getPath());
        $this->assertSame(5, $request->getPositiveInt('id'));
    }

    #[Test]
    public function it_defaults_to_get_and_root_when_the_server_has_neither(): void
    {
        $_GET = [];
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);

        $request = Request::fromGlobals();

        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/', $request->getPath());
    }

    #[Test]
    public function it_defaults_to_get_when_the_method_is_not_a_string(): void
    {
        $_SERVER['REQUEST_METHOD'] = ['POST'];
        $_SERVER['REQUEST_URI'] = '/';

        $this->assertSame('GET', Request::fromGlobals()->getMethod());
    }
}
