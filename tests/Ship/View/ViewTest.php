<?php

declare(strict_types=1);

namespace Tests\Ship\View;

use App\Ship\Paths;
use App\Ship\View\Page;
use App\Ship\View\View;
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

        $view = new View($this->pathsWithCompile($compile));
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
            (new View($this->pathsWithCompile("$blocker/compile")))->render('static.tpl');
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
        $html = $this->getService(View::class)->render('home.tpl');

        $this->assertStringContainsString('<header', $html);
        $this->assertStringContainsString('<main', $html);
        $this->assertStringContainsString('<footer', $html);
        $this->assertStringContainsString('href="/css/app.css"', $html);
        $this->assertStringContainsString('href="/"', $html);
        $this->assertStringContainsString('Blogy.', $html);
        $this->assertStringContainsString('Copyright', $html);
        $this->assertStringContainsString(date('Y'), $html);
        $this->assertStringNotContainsString('style=', $html);
    }

    private function fixtureView(): View
    {
        return new View($this->pathsWithCompile($this->temporaryDirectory() . '/compile'));
    }

    private function pathsWithCompile(string $compileDirectory): Paths
    {
        $root = '/';
        $fixtures = __DIR__ . '/Fixture/templates';

        return new Paths($root, 'migrations', ltrim($fixtures, '/'), ltrim($compileDirectory, '/'));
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
    public function __construct(public readonly string $title)
    {
    }
}
