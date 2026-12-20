<?php

declare(strict_types=1);

namespace Tests\Seo;

use App\Seo\SitemapFileName;
use App\Seo\SitemapFiles;
use App\Ship\Paths;
use Generator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TemporaryRoot;

final class SitemapFilesTest extends TestCase
{
    private TemporaryRoot $root;

    protected function setUp(): void
    {
        $this->root = new TemporaryRoot();
        mkdir($this->publicDirectory());
    }

    protected function tearDown(): void
    {
        $this->root->remove();
    }

    #[Test]
    public function it_writes_an_indented_url_set_and_returns_the_url_count(): void
    {
        $count = $this->files()->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/a', 'http://blogy.lc/b']);

        $expected = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>http://blogy.lc/a</loc>
  </url>
  <url>
    <loc>http://blogy.lc/b</loc>
  </url>
</urlset>
XML;
        $this->assertSame(2, $count);
        $this->assertSame($expected, rtrim($this->read('sitemap-articles-1.xml')));
    }

    #[Test]
    public function it_writes_an_indented_index_listing_every_file(): void
    {
        $this->files()->writeIndex('sitemap.xml', ['http://blogy.lc/sitemap-categories-1.xml', 'http://blogy.lc/sitemap-articles-1.xml']);

        $expected = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap>
    <loc>http://blogy.lc/sitemap-categories-1.xml</loc>
  </sitemap>
  <sitemap>
    <loc>http://blogy.lc/sitemap-articles-1.xml</loc>
  </sitemap>
</sitemapindex>
XML;
        $this->assertSame($expected, rtrim($this->read('sitemap.xml')));
    }

    #[Test]
    public function it_writes_no_last_modified_date(): void
    {
        $this->files()->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/a']);

        $this->assertStringNotContainsString('lastmod', $this->read('sitemap-articles-1.xml'));
    }

    #[Test]
    public function it_escapes_ampersands_and_angle_brackets_and_stays_parseable(): void
    {
        $this->files()->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/a?x=1&y=<2>']);

        $content = $this->read('sitemap-articles-1.xml');
        $this->assertStringContainsString('&amp;', $content);
        $this->assertStringContainsString('&lt;', $content);
        $xml = simplexml_load_string($content);
        $this->assertNotFalse($xml);
        $this->assertSame('http://blogy.lc/a?x=1&y=<2>', (string)$xml->url[0]->loc);
    }

    #[Test]
    public function it_writes_a_valid_empty_url_set_and_returns_zero(): void
    {
        $count = $this->files()->writeUrlSet('sitemap-articles-1.xml', []);

        $content = $this->read('sitemap-articles-1.xml');
        $xml = simplexml_load_string($content);
        $this->assertSame(0, $count);
        $this->assertNotFalse($xml);
        $this->assertSame('urlset', $xml->getName());
        $this->assertCount(0, $xml->url);
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $content);
    }

    #[Test]
    public function it_streams_a_generator_of_ten_thousand_urls(): void
    {
        $count = $this->files()->writeUrlSet('sitemap-articles-1.xml', $this->generate(10000));

        $xml = simplexml_load_string($this->read('sitemap-articles-1.xml'));
        $this->assertSame(10000, $count);
        $this->assertNotFalse($xml);
        $this->assertCount(10000, $xml->url);
        $this->assertSame('http://blogy.lc/article/a-1', (string)$xml->url[0]->loc);
        $this->assertSame('http://blogy.lc/article/a-10000', (string)$xml->url[9999]->loc);
    }

    #[Test]
    public function it_writes_robots_with_the_sitemap_line_only(): void
    {
        $this->files()->writeRobots('http://blogy.lc/sitemap.xml');

        $this->assertSame("User-agent: *\nDisallow:\n\nSitemap: http://blogy.lc/sitemap.xml\n", $this->read('robots.txt'));
    }

    #[Test]
    public function it_replaces_the_previous_content_of_a_file(): void
    {
        $files = $this->files();
        $files->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/old']);

        $files->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/new']);

        $this->assertStringContainsString('http://blogy.lc/new', $this->read('sitemap-articles-1.xml'));
        $this->assertStringNotContainsString('http://blogy.lc/old', $this->read('sitemap-articles-1.xml'));
    }

    #[Test]
    public function it_leaves_the_old_bytes_and_no_temp_file_when_the_source_throws_midway(): void
    {
        $files = $this->files();
        $files->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/old']);
        $before = $this->read('sitemap-articles-1.xml');

        try {
            $files->writeUrlSet('sitemap-articles-1.xml', $this->generateThenFail());
            $this->fail('the failure of the source must propagate');
        } catch (RuntimeException $e) {
            $this->assertSame('source failed', $e->getMessage());
        }

        $this->assertSame($before, $this->read('sitemap-articles-1.xml'));
        $this->assertSame(['sitemap-articles-1.xml'], $this->listDirectory());
    }

    #[Test]
    public function it_creates_no_file_when_the_source_throws_before_any_file_existed(): void
    {
        try {
            $this->files()->writeUrlSet('sitemap-articles-1.xml', $this->generateThenFail());
            $this->fail('the failure of the source must propagate');
        } catch (RuntimeException) {
        }

        $this->assertSame([], $this->listDirectory());
    }

    #[Test]
    public function it_leaves_no_temp_file_after_a_successful_write(): void
    {
        $files = $this->files();
        $files->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/a']);
        $files->writeIndex('sitemap.xml', ['http://blogy.lc/sitemap-articles-1.xml']);
        $files->writeRobots('http://blogy.lc/sitemap.xml');

        $this->assertSame(['robots.txt', 'sitemap-articles-1.xml', 'sitemap.xml'], $this->listDirectory());
    }

    #[Test]
    public function it_fails_when_the_public_directory_does_not_exist(): void
    {
        rmdir($this->publicDirectory());

        $this->expectException(RuntimeException::class);

        $this->files()->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/a']);
    }

    #[Test]
    public function it_fails_to_write_robots_when_the_public_directory_does_not_exist(): void
    {
        rmdir($this->publicDirectory());

        $this->expectException(RuntimeException::class);

        $this->files()->writeRobots('http://blogy.lc/sitemap.xml');
    }

    #[Test]
    public function it_fails_to_write_an_index_when_the_public_directory_does_not_exist(): void
    {
        rmdir($this->publicDirectory());

        $this->expectException(RuntimeException::class);

        $this->files()->writeIndex('sitemap.xml', ['http://blogy.lc/sitemap-articles-1.xml']);
    }

    #[Test]
    public function it_fails_when_the_public_directory_is_not_writable(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root ignores directory permissions');
        }
        chmod($this->publicDirectory(), 0555);

        $this->expectException(RuntimeException::class);

        $this->files()->writeUrlSet('sitemap-articles-1.xml', ['http://blogy.lc/a']);
    }

    #[Test]
    public function it_removes_only_stale_child_sitemaps(): void
    {
        foreach (['sitemap.xml', 'robots.txt', 'sitemap-articles-1.xml', 'sitemap-articles-2.xml', 'sitemap-categories-1.xml', 'favicon.ico', 'other.xml'] as $name) {
            file_put_contents("{$this->publicDirectory()}/$name", 'x');
        }

        $removed = $this->files()->removeStale(['sitemap-articles-1.xml', 'sitemap-categories-1.xml']);

        $this->assertSame(1, $removed);
        $this->assertSame(
            ['favicon.ico', 'other.xml', 'robots.txt', 'sitemap-articles-1.xml', 'sitemap-categories-1.xml', 'sitemap.xml'],
            $this->listDirectory(),
        );
    }

    #[Test]
    public function it_never_removes_the_index_or_robots_even_with_an_empty_keep_list(): void
    {
        foreach (['sitemap.xml', 'robots.txt', 'sitemap-articles-1.xml'] as $name) {
            file_put_contents("{$this->publicDirectory()}/$name", 'x');
        }

        $removed = $this->files()->removeStale([]);

        $this->assertSame(1, $removed);
        $this->assertSame(['robots.txt', 'sitemap.xml'], $this->listDirectory());
    }

    #[Test]
    public function it_removes_nothing_when_every_child_is_kept(): void
    {
        file_put_contents("{$this->publicDirectory()}/sitemap-articles-1.xml", 'x');

        $this->assertSame(0, $this->files()->removeStale(['sitemap-articles-1.xml']));
        $this->assertFileExists("{$this->publicDirectory()}/sitemap-articles-1.xml");
    }

    private function files(): SitemapFiles
    {
        return new SitemapFiles($this->paths(), new SitemapFileName());
    }

    private function paths(): Paths
    {
        return new Paths(
            root: $this->root->getPath(),
            migrationsFolder: 'database/migrations',
            templatesFolder: 'templates',
            compileFolder: 'var/smarty/compile',
            uploadsFolder: 'public/uploads',
            publicFolder: 'public',
            cssFile: 'public/css/app.css',
        );
    }

    private function publicDirectory(): string
    {
        return $this->root->getPath() . '/public';
    }

    private function read(string $name): string
    {
        return (string)file_get_contents("{$this->publicDirectory()}/$name");
    }

    /**
     * @return list<string>
     */
    private function listDirectory(): array
    {
        $names = array_values(array_diff(scandir($this->publicDirectory()) ?: [], ['.', '..']));
        sort($names);

        return $names;
    }

    private function generate(int $count): Generator
    {
        for ($i = 1; $i <= $count; $i++) {
            yield "http://blogy.lc/article/a-$i";
        }
    }

    private function generateThenFail(): Generator
    {
        yield 'http://blogy.lc/a';
        yield 'http://blogy.lc/b';

        throw new RuntimeException('source failed');
    }
}
