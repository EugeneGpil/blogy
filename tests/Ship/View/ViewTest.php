<?php

declare(strict_types=1);

namespace Tests\Ship\View;

use App\Models\HomePage;
use App\Ship\Paths;
use App\Ship\View\JsonLd;
use App\Ship\View\Page;
use App\Ship\View\SeoMeta;
use App\Ship\View\View;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Smarty\Exception;
use Tests\ServiceTestCase;

final class ViewTest extends ServiceTestCase
{
    /** @var list<string> */
    private array $temporaryDirectories = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            $this->removeDirectory($directory);
        }
        parent::tearDown();
    }

    #[Test]
    public function it_escapes_html_in_page_values(): void
    {
        $html = $this->fixtureView()->render('title.tpl', new TitlePage('<b>x</b>'));

        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
    }

    #[Test]
    public function it_escapes_quotes_in_page_values(): void
    {
        $html = $this->fixtureView()->render('title.tpl', new TitlePage('"><script>alert(1)</script>'));

        $this->assertStringNotContainsString('<script>', $html);
    }

    #[Test]
    public function it_renders_a_template_without_a_page(): void
    {
        $this->assertStringContainsString('static', $this->fixtureView()->render('static.tpl'));
    }

    #[Test]
    public function it_assigns_the_page_only_when_given(): void
    {
        $view = $this->fixtureView();

        $this->assertStringContainsString('page-set', $view->render('probe.tpl', new TitlePage('t')));
        $this->assertStringContainsString('page-unset', $view->render('probe.tpl'));
    }

    #[Test]
    public function it_does_not_leak_data_between_renders(): void
    {
        $view = $this->fixtureView();

        $view->render('title.tpl', new TitlePage('first-secret'));
        $second = $view->render('title.tpl', new TitlePage('second'));

        $this->assertStringNotContainsString('first-secret', $second);
        $this->assertStringContainsString('second', $second);
    }

    #[Test]
    public function it_renders_the_same_output_twice(): void
    {
        $view = $this->fixtureView();

        $this->assertSame(
            $view->render('title.tpl', new TitlePage('same')),
            $view->render('title.tpl', new TitlePage('same')),
        );
    }

    #[Test]
    public function it_creates_the_compile_directory_when_missing(): void
    {
        $compile = $this->temporaryDirectory() . '/deep/compile';

        $view = $this->viewWithCompile($compile);
        $view->render('static.tpl');

        $this->assertDirectoryExists($compile);
    }

    #[Test]
    public function it_throws_when_the_compile_directory_cannot_be_created(): void
    {
        $blocker = $this->temporaryDirectory() . '/blocker';
        file_put_contents($blocker, 'x');

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            $this->expectException(RuntimeException::class);
            $this->viewWithCompile("$blocker/compile")->render('static.tpl');
        } finally {
            restore_error_handler();
            $this->assertCount(1, $warnings, 'the failed mkdir is reported as one warning');
            $this->assertStringContainsString('mkdir()', $warnings[0]);
        }
    }

    #[Test]
    public function it_lets_a_missing_template_exception_propagate(): void
    {
        $this->expectException(Exception::class);
        $this->fixtureView()->render('missing.tpl');
    }

    #[Test]
    public function it_renders_the_home_template_inside_the_layout(): void
    {
        $html = $this->getService(View::class)->render('home.tpl', new HomePage([], SeoMeta::forErrorPage('x')));

        $this->assertStringContainsString('<header', $html);
        $this->assertStringContainsString('<main', $html);
        $this->assertStringContainsString('<footer', $html);
        $this->assertStringContainsString('href="/css/app.css?v=', $html);
        $this->assertStringContainsString('href="/"', $html);
        $this->assertStringContainsString('Blogy.', $html);
        $this->assertStringContainsString('Copyright', $html);
        $this->assertStringContainsString(date('Y'), $html);
        $this->assertStringNotContainsString('style=', $html);
    }

    #[Test]
    public function it_renders_the_home_url_function(): void
    {
        $this->assertStringContainsString('href="/"', $this->fixtureView()->render('home-url.tpl'));
    }

    #[Test]
    public function it_renders_the_article_url_function(): void
    {
        $html = $this->fixtureView()->render('article-url.tpl', new TitlePage('seven'));

        $this->assertStringContainsString('href="/article/seven"', $html);
    }

    #[Test]
    public function it_renders_the_category_url_function_percent_encoded(): void
    {
        $html = $this->fixtureView()->render('category-url.tpl', new TitlePage('a&b'));

        $this->assertStringContainsString('href="/category/a%26b"', $html);
    }

    #[Test]
    public function it_prints_nothing_for_a_null_json_ld_schema(): void
    {
        $html = $this->fixtureView()->render('json-ld.tpl', new TitlePage('t'));

        $this->assertSame('', trim($html));
    }

    #[Test]
    public function it_prints_a_json_ld_script_with_the_encoded_data(): void
    {
        $schema = new FixtureJsonLd(['@type' => 'Article', 'url' => 'http://blogy.lc/a/b', 'name' => "caf\u{00e9}"]);

        $html = trim($this->fixtureView()->render('json-ld.tpl', new TitlePage('t', $schema)));

        $this->assertSame(
            "<script type=\"application/ld+json\">{\"@type\":\"Article\",\"url\":\"http://blogy.lc/a/b\",\"name\":\"caf\u{00e9}\"}</script>",
            $html,
        );
    }

    #[Test]
    public function it_keeps_a_hostile_headline_from_closing_the_json_ld_script(): void
    {
        $headline = '</script><script>alert(1)</script> & <b>';
        $schema = new FixtureJsonLd(['headline' => $headline]);

        $html = trim($this->fixtureView()->render('json-ld.tpl', new TitlePage('t', $schema)));

        $this->assertStringNotContainsString('</script><script>', $html);
        $this->assertStringNotContainsString('alert(1)</script>', $html);
        $this->assertSame(1, substr_count($html, '</script>'));
        // Matches one JSON-LD script tag: '<script type="application/ld+json">{}</script>' -> group 1 is '{}'
        $this->assertSame(1, preg_match('#^<script type="application/ld\+json">(.*)</script>$#s', $html, $matches));
        $this->assertSame(['headline' => $headline], json_decode($matches[1] ?? '', true, 512, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function it_requires_a_schema_for_json_ld(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->fixtureView()->render('json-ld-missing.tpl');
    }

    #[Test]
    public function it_requires_a_slug_for_article_url(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->fixtureView()->render('article-url-missing.tpl');
    }

    #[Test]
    public function it_throws_when_category_url_has_no_slug(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->fixtureView()->render('category-url-missing.tpl');
    }

    #[Test]
    public function it_appends_the_css_file_mtime_as_the_version(): void
    {
        $css = $this->temporaryDirectory() . '/app.css';
        file_put_contents($css, 'a{}');
        touch($css, 1700000000);

        $html = $this->homeViewWithCss($css)->render('home.tpl', new HomePage([], SeoMeta::forErrorPage('x')));

        $this->assertStringContainsString('<link rel="stylesheet" href="/css/app.css?v=1700000000">', $html);
    }

    #[Test]
    public function it_changes_the_version_when_the_css_file_changes(): void
    {
        $css = $this->temporaryDirectory() . '/app.css';
        file_put_contents($css, 'a{}');
        touch($css, 1700000000);
        $this->homeViewWithCss($css)->render('home.tpl', new HomePage([], SeoMeta::forErrorPage('x')));

        touch($css, 1800000000);
        $html = $this->homeViewWithCss($css)->render('home.tpl', new HomePage([], SeoMeta::forErrorPage('x')));

        $this->assertStringContainsString('app.css?v=1800000000"', $html);
    }

    #[Test]
    public function it_uses_version_zero_when_the_css_file_is_missing(): void
    {
        $css = $this->temporaryDirectory() . '/missing.css';

        $html = $this->homeViewWithCss($css)->render('home.tpl', new HomePage([], SeoMeta::forErrorPage('x')));

        $this->assertStringContainsString('<link rel="stylesheet" href="/css/app.css?v=0">', $html);
    }

    private function homeViewWithCss(string $cssAbsolutePath): View
    {
        $container = $this->newContainer();
        $templates = ltrim($this->getService(Paths::class)->getTemplatesDirectory(), '/');
        $compile = ltrim($this->temporaryDirectory() . '/compile', '/');
        $css = ltrim($cssAbsolutePath, '/');
        $container->bind(Paths::class, static fn(): Paths => new Paths(
            root: '/',
            migrationsFolder: 'migrations',
            templatesFolder: $templates,
            compileFolder: $compile,
            uploadsFolder: 'public/uploads',
            publicFolder: 'public',
            cssFile: $css,
        ));

        return $container->get(View::class);
    }

    private function fixtureView(): View
    {
        return $this->viewWithCompile($this->temporaryDirectory() . '/compile');
    }

    private function viewWithCompile(string $compileDirectory): View
    {
        return $this->newContainerWithTemplates(__DIR__ . '/Fixture/templates', $compileDirectory)->get(View::class);
    }

    private function temporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/blogy_view_' . getmypid() . '_' . bin2hex(random_bytes(3));
        mkdir($directory, 0777, true);
        $this->temporaryDirectories[] = $directory;

        return $directory;
    }

    private function removeDirectory(string $directory): void
    {
        if (is_file($directory)) {
            unlink($directory);

            return;
        }
        if (!is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $this->removeDirectory("$directory/$entry");
        }
        rmdir($directory);
    }
}

final class TitlePage implements Page
{
    public SeoMeta $seo;

    public function __construct(public readonly string $title, ?JsonLd $schema = null)
    {
        $this->seo = $schema === null
            ? SeoMeta::forErrorPage($title)
            : SeoMeta::indexable(title: $title, description: '', canonicalUrl: 'http://blogy.lc/', schema: $schema);
    }
}

final class FixtureJsonLd implements JsonLd
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private readonly array $data)
    {
    }

    public function getJsonLdData(): array
    {
        return $this->data;
    }
}
