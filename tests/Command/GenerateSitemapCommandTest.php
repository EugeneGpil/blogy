<?php

declare(strict_types=1);

namespace Tests\Command;

use App\Command\GenerateSitemapCommand;
use App\Command\SyncCategoryViewsCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\Seo\SitemapTestCase;

final class GenerateSitemapCommandTest extends SitemapTestCase
{
    #[Test]
    public function it_is_named_sitemap_generate(): void
    {
        $this->assertSame('sitemap:generate', GenerateSitemapCommand::NAME);
    }

    #[Test]
    public function it_prints_one_summary_line_and_exits_with_zero(): void
    {
        $this->insertCategory('A', 'a');
        $this->insertCategory('B', 'b');
        $this->insertArticleWithId(1);
        $this->insertArticleWithId(2);

        $result = $this->runCommand(GenerateSitemapCommand::NAME, [], $this->sitemapContainer());

        $this->assertSame(['sitemap: 5 urls in 2 files, 0 stale files removed'], $result->outputLines);
        $this->assertSame([], $result->errorLines);
        $this->assertSame(0, $result->exitCode());
        $this->assertContains('sitemap.xml', $this->listPublicFiles());
    }

    #[Test]
    public function it_reports_the_stale_files_it_removed(): void
    {
        file_put_contents($this->publicDirectory() . '/sitemap-articles-9.xml', 'old');

        $result = $this->runCommand(GenerateSitemapCommand::NAME, [], $this->sitemapContainer());

        $this->assertSame(['sitemap: 1 urls in 1 files, 1 stale files removed'], $result->outputLines);
    }

    #[Test]
    public function it_exits_with_one_and_a_prefixed_error_line_when_app_url_is_missing(): void
    {
        putenv('APP_URL');

        $result = $this->runCommand(GenerateSitemapCommand::NAME, [], $this->sitemapContainer());

        $this->assertSame(1, $result->exitCode());
        $this->assertSame([], $result->outputLines);
        $this->assertCount(1, $result->errorLines);
        $this->assertStringStartsWith('sitemap:', $result->errorLines[0]);
        $this->assertSame([], $this->listPublicFiles());
    }

    #[Test]
    public function it_is_registered_in_the_command_list(): void
    {
        $commands = require $this->getPaths()->resolvePath('config/commands.php');

        $this->assertArrayHasKey(GenerateSitemapCommand::class, $commands);
    }

    #[Test]
    public function it_is_scheduled_daily_next_to_the_ten_minute_views_sync(): void
    {
        $schedule = require $this->getPaths()->resolvePath('config/schedule.php');

        $this->assertSame(24 * 60, $schedule[GenerateSitemapCommand::class]);
        $this->assertSame(10, $schedule[SyncCategoryViewsCommand::class]);
    }
}
