<?php

declare(strict_types=1);

namespace Tests\Ship\Http;

use App\Ship\Http\SiteUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SiteUrlTest extends TestCase
{
    private string|false $savedAppUrl = false;

    protected function setUp(): void
    {
        $this->savedAppUrl = getenv('APP_URL');
    }

    protected function tearDown(): void
    {
        putenv($this->savedAppUrl === false ? 'APP_URL' : "APP_URL=$this->savedAppUrl");
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function baseUrls(): array
    {
        return [
            'without a trailing slash' => ['http://blogy.lc', '/a', 'http://blogy.lc/a'],
            'with a trailing slash' => ['http://blogy.lc/', '/a', 'http://blogy.lc/a'],
            'root path' => ['http://blogy.lc', '/', 'http://blogy.lc/'],
            'root path and trailing slash' => ['http://blogy.lc/', '/', 'http://blogy.lc/'],
            'query string' => ['http://blogy.lc', '/category/x?page=2', 'http://blogy.lc/category/x?page=2'],
        ];
    }

    #[Test]
    #[DataProvider('baseUrls')]
    public function it_joins_the_app_url_and_a_path_with_one_slash(string $appUrl, string $path, string $expected): void
    {
        putenv("APP_URL=$appUrl");

        $this->assertSame($expected, (new SiteUrl())->absolute($path));
    }

    #[Test]
    public function it_fails_when_app_url_is_not_set(): void
    {
        putenv('APP_URL');

        $this->expectException(RuntimeException::class);

        (new SiteUrl())->absolute('/a');
    }

    #[Test]
    public function it_fails_when_app_url_is_empty(): void
    {
        putenv('APP_URL=');

        $this->expectException(RuntimeException::class);

        (new SiteUrl())->absolute('/a');
    }
}
