<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

use App\Ship\Console\CommandResult;
use App\Ship\Paths;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class ScheduleRunCommandTest extends DatabaseTestCase
{
    private ?string $publicDirectory = null;
    private string|false $savedAppUrl = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->applyMigrations();
        $this->savedAppUrl = getenv('APP_URL');
        putenv('APP_URL=http://blogy.lc');
    }

    protected function tearDown(): void
    {
        putenv($this->savedAppUrl === false ? 'APP_URL' : "APP_URL=$this->savedAppUrl");
        if ($this->publicDirectory !== null) {
            array_map('unlink', glob("$this->publicDirectory/*") ?: []);
            rmdir($this->publicDirectory);
        }
        parent::tearDown();
    }

    #[Test]
    public function it_runs_a_due_job_and_reports_it_on_the_output_lines(): void
    {
        $this->seedUnsyncedLink();

        $result = $this->runTick();

        $this->assertSame(
            ['category-views: 1 rows synced', 'sitemap: 3 urls in 2 files, 0 stale files removed'],
            $result->outputLines,
        );
        $this->assertSame([], $result->errorLines);
        $this->assertSame(5, $this->linkViews());
    }

    #[Test]
    public function it_prints_nothing_when_no_job_is_due(): void
    {
        $this->seedUnsyncedLink();
        $this->runTick();
        $this->pdo()->exec('UPDATE articles SET views = 9 WHERE id = 1');

        $result = $this->runTick();

        $this->assertSame([], $result->outputLines);
        $this->assertSame([], $result->errorLines);
        $this->assertSame(0, $result->exitCode());
        $this->assertSame(5, $this->linkViews());
    }

    #[Test]
    public function it_reports_a_failing_job_on_the_error_lines(): void
    {
        $this->seedUnsyncedLink();
        $this->pdo()->exec('DROP TABLE article_category');

        $result = $this->runTick();

        $this->assertSame(['sitemap: 3 urls in 2 files, 0 stale files removed'], $result->outputLines);
        $this->assertCount(1, $result->errorLines);
        $this->assertStringStartsWith('schedule: category-views: SQLSTATE', $result->errorLines[0]);
        $this->assertSame(1, $result->exitCode());
    }

    private function runTick(): CommandResult
    {
        $this->publicDirectory ??= sys_get_temp_dir() . '/blogy_public_' . getmypid() . '_' . bin2hex(random_bytes(3));
        is_dir($this->publicDirectory) || mkdir($this->publicDirectory, 0777, true);
        $root = $this->getPaths();
        $folder = ltrim($this->publicDirectory, '/');
        $container = $this->container();
        $container->bind(Paths::class, static fn(): Paths => new Paths(
            root: '/',
            migrationsFolder: ltrim($root->getMigrationsDirectory(), '/'),
            templatesFolder: ltrim($root->getTemplatesDirectory(), '/'),
            compileFolder: ltrim($root->getCompileDirectory(), '/'),
            uploadsFolder: ltrim($root->getUploadsDirectory(), '/'),
            publicFolder: $folder,
            cssFile: ltrim($root->getRoot(), '/') . '/public/css/app.css',
        ));

        return $this->runCommand('schedule:run', [], $container);
    }

    private function seedUnsyncedLink(): void
    {
        $category = $this->insertCategory('PHP');
        $this->pdo()
            ->prepare('INSERT INTO articles (id, title, slug, announce, content, views) VALUES (1, ?, ?, ?, ?, ?)')
            ->execute(['Title', 'title', 'Announce', 'Content', 5]);
        $this->pdo()->exec("INSERT INTO article_category (article_id, category_id, published_at, views) VALUES (1, $category, '2024-01-02 03:04:05', 0)");
    }

    private function linkViews(): int
    {
        return (int)$this->fetchValue('SELECT views FROM article_category WHERE article_id = 1');
    }
}
