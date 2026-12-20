<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class ScheduleRunCommandTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->applyMigrations();
    }

    #[Test]
    public function it_runs_a_due_job_and_reports_it_on_the_output_lines(): void
    {
        $this->seedUnsyncedLink();

        $result = $this->runCommand('schedule:run');

        $this->assertSame(['category-views: 1 rows synced'], $result->outputLines);
        $this->assertSame([], $result->errorLines);
        $this->assertSame(5, $this->linkViews());
    }

    #[Test]
    public function it_prints_nothing_when_no_job_is_due(): void
    {
        $this->seedUnsyncedLink();
        $this->runCommand('schedule:run');
        $this->pdo()->exec('UPDATE articles SET views = 9 WHERE id = 1');

        $result = $this->runCommand('schedule:run');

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

        $result = $this->runCommand('schedule:run');

        $this->assertSame([], $result->outputLines);
        $this->assertCount(1, $result->errorLines);
        $this->assertStringStartsWith('schedule: category-views: SQLSTATE', $result->errorLines[0]);
        $this->assertSame(1, $result->exitCode());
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
