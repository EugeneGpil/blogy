<?php

declare(strict_types=1);

namespace Tests\Console;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Console\ConsoleTestCase;

final class ConsoleEntryTest extends ConsoleTestCase
{
    private const COMMANDS = ['category-views:sync', 'db:seed', 'migrate', 'migrate:fresh', 'migrate:rollback', 'schedule:run', 'sitemap:generate'];

    /**
     * @return array<string, array{0: list<string>}>
     */
    public static function listWords(): array
    {
        return [
            'no argument' => [[]],
            'list' => [['list']],
            'help' => [['help']],
            'double dash help' => [['--help']],
        ];
    }

    /**
     * @param list<string> $words
     */
    #[Test]
    #[DataProvider('listWords')]
    public function it_lists_all_seven_commands_with_exit_zero_and_no_database(array $words): void
    {
        $result = $this->runWords($words, ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1'], ['DB_PASSWORD']);

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame('', $result->stderr);
        $this->assertStringStartsWith("available commands:\n", $result->stdout);
        foreach (self::COMMANDS as $command) {
            // Matches a listed command: "  migrate               apply the pending migrations" -> match for "migrate"
            $this->assertMatchesRegularExpression('/^  ' . preg_quote($command, '/') . ' +\S/m', $result->stdout, "$command must be listed");
        }
    }

    #[Test]
    public function it_lists_the_commands_sorted_by_name(): void
    {
        $result = $this->runConsole('list');

        // Matches a command line: "  migrate:fresh       drop every table" -> "migrate:fresh"
        preg_match_all('/^  (\S+) +\S/m', $result->stdout, $matches);

        $this->assertSame(self::COMMANDS, $matches[1]);
    }

    #[Test]
    public function it_aligns_every_description_in_one_column(): void
    {
        $result = $this->runConsole('list');

        // Matches a command line: "  migrate       apply it" -> "  migrate       " (name, padding, gap)
        preg_match_all('/^(  \S+ +)\S/m', $result->stdout, $matches);
        $columns = array_unique(array_map('strlen', $matches[1]));

        $this->assertCount(7, $matches[1]);
        $this->assertCount(1, $columns, 'every description must start in the same column');
        $this->assertSame(strlen('  category-views:sync  '), $columns[0], 'the column is the longest name plus a two-space gap');
    }

    #[Test]
    public function it_reports_an_unknown_command_with_exit_one(): void
    {
        $result = $this->runConsole('nope');

        $this->assertSame(1, $result->exitCode);
        $this->assertSame('', $result->stdout);
        $this->assertSame("console: unknown command nope\nrun \"list\" to see the commands\n", $result->stderr);
    }

    #[Test]
    public function it_reports_an_unknown_command_without_a_database(): void
    {
        $result = $this->runConsole('nope', [], ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $this->assertSame("console: unknown command nope\nrun \"list\" to see the commands\n", $result->stderr);
    }

    #[Test]
    public function it_has_no_schedule_job_command(): void
    {
        $result = $this->runConsole('schedule:job', ['nope']);

        $this->assertSame(1, $result->exitCode);
        $this->assertSame('', $result->stdout);
        $this->assertSame("console: unknown command schedule:job\nrun \"list\" to see the commands\n", $result->stderr);
    }

    #[Test]
    public function it_lists_exactly_the_seven_commands(): void
    {
        $result = $this->runConsole('list');

        // Matches a command line: "  migrate:fresh       drop every table" -> "migrate:fresh"
        preg_match_all('/^  (\S+) +\S/m', $result->stdout, $matches);

        $this->assertSame(self::COMMANDS, $matches[1]);
        $this->assertCount(7, $matches[1]);
    }

    #[Test]
    public function it_syncs_category_views_through_the_entry(): void
    {
        $this->migrateOk();

        $result = $this->runConsole('category-views:sync');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame("category-views: 0 rows synced\n", $result->stdout);
        $this->assertSame('', $result->stderr);
    }

    #[Test]
    public function it_runs_migrate_through_the_entry(): void
    {
        $result = $this->runConsole('migrate');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame("migrated 0001_create_tables.sql\n", $result->stdout);
    }

    #[Test]
    public function it_prefixes_a_database_error_with_the_command_group(): void
    {
        $migrate = $this->runConsole('migrate', [], ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);
        $schedule = $this->runConsole('schedule:run', [], ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $this->assertSame(1, $migrate->exitCode);
        $this->assertSame(1, $schedule->exitCode);
        $this->assertStringStartsWith('migrate: ', $migrate->stderr);
        $this->assertStringStartsWith('schedule: ', $schedule->stderr);
        $this->assertSame(1, substr_count($migrate->stderr, "\n"), 'one clean line');
        $this->assertSame(1, substr_count($schedule->stderr, "\n"), 'one clean line');
    }

    #[Test]
    public function it_has_removed_the_old_entry_scripts(): void
    {
        $root = $this->getPaths()->getRoot();

        $this->assertFileDoesNotExist("$root/bin/migrate.php");
        $this->assertFileDoesNotExist("$root/bin/schedule.php");
        $this->assertFileExists("$root/bin/bootstrap.php");
        $this->assertFileExists("$root/bin/console.php");
    }
}
