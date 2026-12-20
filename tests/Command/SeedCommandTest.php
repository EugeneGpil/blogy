<?php

declare(strict_types=1);

namespace Tests\Command;

use App\Ship\Console\CommandResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;
use Tests\Support\TemporaryRoot;

final class SeedCommandTest extends DatabaseTestCase
{
    private TemporaryRoot $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = new TemporaryRoot();
        $this->migrateOk();
    }

    protected function tearDown(): void
    {
        $this->root->remove();
        parent::tearDown();
    }

    #[Test]
    public function it_seeds_the_defaults_and_reports_the_counts(): void
    {
        $result = $this->seed([]);

        $this->assertSame([], $result->errorLines);
        $this->assertSame(0, $result->exitCode());
        $this->assertCount(1, $result->outputLines);
        $this->assertMatchesRegularExpression('/^Seeded 5 categories, 60 articles in \d+\.\d s$/', $result->outputLines[0]);
        $this->assertSame(60, $this->countRows('articles'));
    }

    #[Test]
    public function it_replaces_the_content_with_fresh_and_reports_the_new_counts(): void
    {
        $this->seed(['--articles=10', '--categories=3']);

        $result = $this->seed(['--fresh', '--articles=3', '--categories=2']);

        $this->assertSame([], $result->errorLines);
        $this->assertMatchesRegularExpression('/^Seeded 2 categories, 3 articles in \d+\.\d s$/', $result->outputLines[0]);
        $this->assertSame(2, $this->countRows('categories'));
        $this->assertSame(3, $this->countRows('articles'));
        $this->assertCount(12, $this->root->listArticleFiles());
    }

    #[Test]
    public function it_refuses_a_filled_blog_without_fresh(): void
    {
        $this->seed(['--articles=3', '--categories=2']);

        $result = $this->seed(['--articles=4', '--categories=2']);

        $this->assertSame(1, $result->exitCode());
        $this->assertCount(1, $result->errorLines);
        $this->assertStringStartsWith('db: ', $result->errorLines[0]);
        $this->assertStringContainsString('--fresh', $result->errorLines[0]);
        $this->assertSame(3, $this->countRows('articles'));
    }

    /**
     * @return array<string, array{0: list<string>}>
     */
    public static function badOptions(): array
    {
        return [
            'unknown option' => [['--bogus=1']],
            'categories too low' => [['--categories=1']],
            'articles too high' => [['--articles=5001']],
            'seed negative' => [['--seed=-1']],
            'duplicate seed' => [['--seed=1', '--seed=2']],
            'fresh with a value' => [['--fresh=1']],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('badOptions')]
    public function it_reports_a_bad_option_as_an_error_line_and_writes_nothing(array $arguments): void
    {
        $result = $this->seed($arguments);

        $this->assertSame(1, $result->exitCode());
        $this->assertCount(1, $result->errorLines);
        $this->assertStringStartsWith('db: ', $result->errorLines[0]);
        $this->assertSame([], $result->outputLines);
        $this->assertSame(0, $this->countRows('categories'));
        $this->assertSame([], $this->root->listArticleFiles());
    }

    #[Test]
    public function it_seeds_the_same_content_for_the_same_seed(): void
    {
        $this->seed(['--articles=5', '--categories=3', '--seed=11']);
        $first = array_column($this->fetchRows('SELECT title FROM articles ORDER BY id'), 'title');

        $this->seed(['--fresh', '--articles=5', '--categories=3', '--seed=11']);

        $this->assertSame($first, array_column($this->fetchRows('SELECT title FROM articles ORDER BY id'), 'title'));
    }

    /**
     * @param list<string> $arguments
     */
    private function seed(array $arguments): CommandResult
    {
        $container = $this->container();
        $this->bindPaths($container, $this->root->getPath(), 'database/migrations', 'templates', 'var/smarty/compile');

        return $this->runCommand('db:seed', $arguments, $container);
    }
}
