<?php

declare(strict_types=1);

namespace Tests\Scheduler;

use App\Command\SyncCategoryViewsCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Console\ConsoleTestCase;
use Tests\Ship\Console\ProcessResult;

final class ScheduleConsoleTest extends ConsoleTestCase
{
    private const SITEMAP_REFUSED = "schedule: sitemap: APP_URL must be set to the public site address\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
    }

    #[Test]
    public function it_runs_a_due_job_and_prints_one_done_line(): void
    {
        $this->seedUnsyncedLink(5);

        $result = $this->runScheduleTick();

        $this->assertStringStartsWith("category-views: 1 rows synced\n", $result->stdout);
        $this->assertSame(self::SITEMAP_REFUSED, $result->stderr);
        $this->assertSame(1, $result->exitCode);
        $this->assertSame(5, $this->linkViews());
    }

    #[Test]
    public function it_prints_nothing_when_no_job_is_due(): void
    {
        $this->seedUnsyncedLink(5);
        $this->runScheduleTick();
        $this->pdo()->exec('UPDATE articles SET views = 9 WHERE id = 1');

        $result = $this->runScheduleTick();

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame('', $result->stdout);
        $this->assertSame('', $result->stderr);
        $this->assertSame(5, $this->linkViews(), 'a job that is not due must not run');
    }

    #[Test]
    public function it_prints_done_with_zero_rows_when_there_is_nothing_to_sync(): void
    {
        $result = $this->runScheduleTick();

        $this->assertStringStartsWith("category-views: 0 rows synced\n", $result->stdout);
        $this->assertSame(self::SITEMAP_REFUSED, $result->stderr);
    }

    #[Test]
    public function it_syncs_category_views_even_when_the_scheduled_job_is_not_due(): void
    {
        $this->seedUnsyncedLink(5);
        $this->runScheduleTick();
        $this->pdo()->exec('UPDATE articles SET views = 9 WHERE id = 1');

        $result = $this->syncCategoryViews();

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame("category-views: 1 rows synced\n", $result->stdout);
        $this->assertSame('', $result->stderr);
        $this->assertSame(9, $this->linkViews());
    }

    #[Test]
    public function it_syncs_category_views_on_a_fresh_database(): void
    {
        $result = $this->syncCategoryViews();

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame("category-views: 0 rows synced\n", $result->stdout);
    }

    #[Test]
    public function it_keeps_the_scheduled_run_due_after_a_manual_sync(): void
    {
        $this->seedUnsyncedLink(5);
        $this->syncCategoryViews();

        $result = $this->runScheduleTick();

        $this->assertStringStartsWith("category-views: 0 rows synced\n", $result->stdout);
    }

    #[Test]
    public function it_has_no_schedule_job_command_any_more(): void
    {
        $result = $this->runConsole('schedule:job', ['sync-category-views']);

        $this->assertSame(1, $result->exitCode);
        $this->assertSame('', $result->stdout);
        $this->assertSame("console: unknown command schedule:job\nrun \"list\" to see the commands\n", $result->stderr);
    }

    #[Test]
    public function it_leaves_the_claim_table_untouched_on_a_manual_sync(): void
    {
        $this->syncCategoryViews();

        $this->assertSame(0, $this->countRows('scheduled_commands'));
    }

    /**
     * @return array<string, array{0: string, 1: list<string>, 2: string}>
     */
    public static function badUsages(): array
    {
        return [
            'run with a word' => ['schedule:run', ['sync-category-views'], 'schedule:run'],
            'run with the old run flag' => ['schedule:run', ['--run=sync-category-views'], 'schedule:run'],
            'run with two words' => ['schedule:run', ['foo', 'bar'], 'schedule:run'],
        ];
    }

    /**
     * @param string $commandName
     * @param list<string> $arguments
     * @param string $commandInUsage
     */
    #[Test]
    #[DataProvider('badUsages')]
    public function it_prints_one_usage_line_and_runs_nothing_on_wrong_arguments(string $commandName, array $arguments, string $commandInUsage): void
    {
        $this->seedUnsyncedLink(5);

        $result = $this->runConsole($commandName, $arguments);

        $this->assertSame(1, $result->exitCode);
        $this->assertSame('', $result->stdout);
        $this->assertSame("schedule: usage: php bin/console.php $commandInUsage\n", $result->stderr);
        $this->assertSame(0, $this->linkViews(), 'no job may run on a bad invocation');
    }

    /**
     * @return array<string, array{0: list<string>}>
     */
    public static function syncExtraArguments(): array
    {
        return [
            'one word' => [['foo']],
            'job name' => [['sync-category-views']],
            'empty string' => [['']],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('syncExtraArguments')]
    public function it_prints_one_usage_line_and_syncs_nothing_when_category_views_sync_gets_arguments(array $arguments): void
    {
        $this->seedUnsyncedLink(5);

        $result = $this->runConsole(SyncCategoryViewsCommand::NAME, $arguments);

        $this->assertSame(1, $result->exitCode);
        $this->assertSame('', $result->stdout);
        $this->assertSame("category-views: usage: php bin/console.php category-views:sync\n", $result->stderr);
        $this->assertSame(0, $this->linkViews());
    }

    #[Test]
    public function it_reports_the_sync_usage_line_without_opening_a_database_connection(): void
    {
        $result = $this->runConsole(SyncCategoryViewsCommand::NAME, ['x'], ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $this->assertSame("category-views: usage: php bin/console.php category-views:sync\n", $result->stderr);
    }

    #[Test]
    public function it_fails_with_one_prefixed_line_when_the_database_is_down_for_the_sync(): void
    {
        $result = $this->runConsole(SyncCategoryViewsCommand::NAME, [], ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $this->assertSame(1, $result->exitCode);
        $this->assertStringStartsWith('category-views: ', $result->stderr);
        $this->assertSingleCleanErrorLine($result);
    }

    #[Test]
    public function it_reports_the_usage_line_without_opening_a_database_connection(): void
    {
        $result = $this->runConsole('schedule:run', ['x'], ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $this->assertSame("schedule: usage: php bin/console.php schedule:run\n", $result->stderr);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function oldFlags(): array
    {
        return [
            'unknown flag' => ['--bogus'],
            'run flag' => ['--run=sync-category-views'],
            'run flag without value' => ['--run'],
            'fresh flag' => ['--fresh'],
            'bare job name' => ['sync-category-views'],
        ];
    }

    #[Test]
    #[DataProvider('oldFlags')]
    public function it_treats_an_old_flag_or_a_bare_word_as_an_unknown_command(string $word): void
    {
        $this->seedUnsyncedLink(5);

        $result = $this->runConsole($word);

        $this->assertSame(1, $result->exitCode);
        $this->assertSame('', $result->stdout);
        $this->assertSame("console: unknown command $word\nrun \"list\" to see the commands\n", $result->stderr);
        $this->assertSame(0, $this->linkViews());
    }

    #[Test]
    public function it_reports_a_failing_job_on_stderr_and_exits_with_one(): void
    {
        $this->seedUnsyncedLink(5);
        $this->pdo()->exec('DROP TABLE article_category');

        $result = $this->runScheduleTick();

        $this->assertSame(1, $result->exitCode);
        $this->assertStringNotContainsString('rows synced', $result->stdout);
        $this->assertStringStartsWith('schedule: category-views: SQLSTATE', $result->stderr);
        $this->assertStringContainsString('schedule: sitemap: APP_URL', $result->stderr);
        $this->assertStringNotContainsString('Stack trace', $result->stderr);
    }

    #[Test]
    public function it_does_not_retry_a_failed_job_before_the_next_interval(): void
    {
        $this->seedUnsyncedLink(5);
        $this->pdo()->exec('DROP TABLE article_category');
        $this->runScheduleTick();

        $second = $this->runScheduleTick();

        $this->assertSame(0, $second->exitCode, $second->stderr);
        $this->assertSame('', $second->stdout);
        $this->assertSame(2, $this->countRows('scheduled_commands'), 'one claim row per scheduled job');
    }

    #[Test]
    public function it_reports_a_failing_manual_sync_on_stderr_and_exits_with_one(): void
    {
        $this->seedUnsyncedLink(5);
        $this->pdo()->exec('DROP TABLE article_category');

        $result = $this->syncCategoryViews();

        $this->assertSame(1, $result->exitCode);
        $this->assertStringStartsWith('category-views: SQLSTATE', $result->stderr);
        $this->assertSingleCleanErrorLine($result);
    }

    #[Test]
    #[DataProvider('requiredVariables')]
    public function it_fails_with_one_stderr_line_when_an_env_variable_is_missing(string $variable): void
    {
        $result = $this->runScheduleTick(envRemovals: [$variable]);

        $this->assertSame(1, $result->exitCode);
        $this->assertSingleCleanErrorLine($result);
        $this->assertStringStartsWith('schedule: ', $result->stderr);
        $this->assertStringContainsString($variable, $result->stderr);
    }

    #[Test]
    public function it_fails_with_one_stderr_line_when_the_database_is_down(): void
    {
        $result = $this->runScheduleTick(envOverrides: ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $this->assertSame(1, $result->exitCode);
        $this->assertStringStartsWith('schedule: ', $result->stderr);
        $this->assertSingleCleanErrorLine($result);
    }

    #[Test]
    public function it_fails_with_one_stderr_line_on_wrong_credentials(): void
    {
        $result = $this->runScheduleTick(envOverrides: ['DB_PASSWORD' => 'definitely-wrong-password']);

        $this->assertSame(1, $result->exitCode);
        $this->assertStringStartsWith('schedule: ', $result->stderr);
        $this->assertSingleCleanErrorLine($result);
        $this->assertStringNotContainsString('definitely-wrong-password', $result->stderr);
    }

    /**
     * @param array<string, string> $envOverrides
     * @param list<string> $envRemovals
     * @return ProcessResult
     */
    private function runScheduleTick(array $envOverrides = [], array $envRemovals = []): ProcessResult
    {
        return $this->runConsole('schedule:run', [], $envOverrides, $envRemovals);
    }

    private function syncCategoryViews(): ProcessResult
    {
        return $this->runConsole(SyncCategoryViewsCommand::NAME);
    }

    private function seedUnsyncedLink(int $articleViews): void
    {
        $category = $this->insertCategory('PHP');
        $this->pdo()
            ->prepare('INSERT INTO articles (id, title, slug, announce, content, views) VALUES (1, ?, ?, ?, ?, ?)')
            ->execute(['Title', 'title', 'Announce', 'Content', $articleViews]);
        $this->pdo()->exec("INSERT INTO article_category (article_id, category_id, published_at, views) VALUES (1, $category, '2024-01-02 03:04:05', 0)");
    }

    private function linkViews(): int
    {
        return (int)$this->fetchValue('SELECT views FROM article_category WHERE article_id = 1');
    }

    private function assertSingleCleanErrorLine(ProcessResult $result): void
    {
        $lines = array_filter(explode("\n", trim($result->stderr)), static fn(string $line): bool => $line !== '');
        $this->assertCount(1, $lines, "stderr must be exactly one line, got: $result->stderr");
        $this->assertStringNotContainsString('Stack trace', $result->stderr);
        $this->assertStringNotContainsString('Warning', $result->stderr);
        $this->assertStringNotContainsString('Fatal error', $result->stderr);
        // Matches a stack frame start: "#0 /app/x.php(3)" -> "#0 "
        $this->assertDoesNotMatchRegularExpression('/#\d+ /', $result->stderr, 'no stack frames');
    }
}
