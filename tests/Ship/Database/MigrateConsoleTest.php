<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Console\ConsoleTestCase;
use Tests\Ship\Console\ProcessResult;

final class MigrateConsoleTest extends ConsoleTestCase
{
    #[Test]
    public function it_creates_all_five_tables_and_reports_the_migration(): void
    {
        $result = $this->runMigrate();

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame('', $result->stderr);
        $this->assertSame("migrated 0001_create_tables.sql\n", $result->stdout);
        $this->assertSame(self::TABLES, $this->tableNamesSorted(self::TABLES));
        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_prints_nothing_to_migrate_on_a_second_run(): void
    {
        $this->migrateOk();
        $before = $this->pdo()->query('SHOW CREATE TABLE articles')->fetch()['Create Table'];

        $result = $this->runMigrate();

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame('', $result->stderr);
        $this->assertSame("nothing to migrate\n", $result->stdout);
        $this->assertSame($before, $this->pdo()->query('SHOW CREATE TABLE articles')->fetch()['Create Table']);
    }

    #[Test]
    public function it_rolls_back_the_last_batch_and_reports_it(): void
    {
        $this->migrateOk();

        $result = $this->runConsole('migrate:rollback');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame('', $result->stderr);
        $this->assertSame("rolled back 0001_create_tables.sql\n", $result->stdout);
        $this->assertSame(['migrations'], $this->tableNames());
    }

    #[Test]
    public function it_prints_nothing_to_roll_back_the_second_time(): void
    {
        $this->migrateOk();
        $this->migrateOk('migrate:rollback');

        $result = $this->runConsole('migrate:rollback');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame('', $result->stderr);
        $this->assertSame("nothing to roll back\n", $result->stdout);
    }

    #[Test]
    public function it_prints_nothing_to_roll_back_on_a_database_that_was_never_migrated(): void
    {
        $result = $this->runConsole('migrate:rollback');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame("nothing to roll back\n", $result->stdout);
    }

    #[Test]
    public function it_migrates_again_after_a_rollback(): void
    {
        $this->migrateOk();
        $this->migrateOk('migrate:rollback');

        $result = $this->runMigrate();

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame("migrated 0001_create_tables.sql\n", $result->stdout);
        $this->assertSame(self::TABLES, $this->tableNamesSorted(self::TABLES));
    }

    #[Test]
    public function it_prints_a_dropped_line_per_existing_table_then_the_migrated_line_with_fresh(): void
    {
        $this->migrateOk();

        $result = $this->runConsole('migrate:fresh');

        $lines = explode("\n", rtrim($result->stdout, "\n"));
        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertEqualsCanonicalizing(
            ['dropped article_category', 'dropped images', 'dropped articles', 'dropped categories', 'dropped scheduled_commands', 'dropped migrations'],
            array_slice($lines, 0, 6),
        );
        $this->assertSame('migrated 0001_create_tables.sql', $lines[6]);
        $this->assertCount(7, $lines);
        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_prints_no_dropped_lines_on_an_empty_database_with_fresh(): void
    {
        $result = $this->runConsole('migrate:fresh');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame("migrated 0001_create_tables.sql\n", $result->stdout);
    }

    #[Test]
    public function it_drops_an_unknown_extra_table_with_fresh_and_ends_migrated(): void
    {
        $this->migrateOk();
        $this->pdo()->exec('CREATE TABLE stranger (id INT NOT NULL)');

        $result = $this->runConsole('migrate:fresh');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertStringContainsString("dropped stranger\n", $result->stdout);
        $this->assertFalse($this->hasTable('stranger'));
        $this->assertSame(self::TABLES, $this->tableNamesSorted(self::TABLES));
        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_drops_foreign_key_tables_in_any_order_with_fresh(): void
    {
        $this->migrateOk();
        $this->pdo()->exec('CREATE TABLE zzz_parent (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo()->exec('CREATE TABLE aaa_child (id INT NOT NULL, parent_id INT NOT NULL, FOREIGN KEY (parent_id) REFERENCES zzz_parent (id)) ENGINE=InnoDB');

        $result = $this->runConsole('migrate:fresh');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertFalse($this->hasTable('zzz_parent'));
        $this->assertFalse($this->hasTable('aaa_child'));
    }

    #[Test]
    public function it_drops_the_recreated_tables_again_on_a_second_fresh_run(): void
    {
        $this->migrateOk('migrate:fresh');

        $result = $this->runConsole('migrate:fresh');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame(6, substr_count($result->stdout, 'dropped '));
        $this->assertSame(1, substr_count($result->stdout, 'migrated 0001_create_tables.sql'));
        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_leaves_foreign_key_checks_enabled_after_fresh(): void
    {
        $this->runConsole('migrate:fresh');

        $this->assertSame(1, (int)$this->pdo()->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn());
    }

    #[Test]
    public function it_exits_with_one_stderr_line_when_a_file_is_missing_for_an_applied_migration(): void
    {
        $this->migrateOk();
        $this->pdo()->exec("INSERT INTO migrations (name, batch) VALUES ('0002_ghost.sql', 2)");

        $result = $this->runMigrate();

        $this->assertSame(1, $result->exitCode);
        $this->assertSingleCleanErrorLine($result);
        $this->assertStringStartsWith('migrate: ', $result->stderr);
        $this->assertStringContainsString('0002_ghost.sql', $result->stderr);
    }

    #[Test]
    public function it_keeps_existing_rows_on_a_plain_migrate(): void
    {
        $this->migrateOk();
        $categoryId = $this->insertCategory('PHP');
        $articleId = $this->insertArticle('Kept');
        $this->pdo()->exec("INSERT INTO article_category (article_id, category_id, published_at) VALUES ($articleId, $categoryId, '2024-01-02 03:04:05')");
        $this->pdo()->exec(
            "INSERT INTO images (model_type, model_id, variant, path, width, height)
             VALUES ('article', $articleId, 'mobile.fallback', 'a.jpg', 10, 10)",
        );

        $this->migrateOk();

        $this->assertSame(1, $this->countRows('categories'));
        $this->assertSame(1, $this->countRows('articles'));
        $this->assertSame(1, $this->countRows('article_category'));
        $this->assertSame(1, $this->countRows('images'));
    }

    #[Test]
    public function it_keeps_scheduled_job_rows_on_a_plain_migrate(): void
    {
        $this->migrateOk();
        $this->pdo()->exec("INSERT INTO scheduled_commands (name, last_run_at) VALUES ('job', '2024-01-02 03:04:05')");

        $this->migrateOk();

        $this->assertSame(1, $this->countRows('scheduled_commands'));
    }

    #[Test]
    public function it_empties_all_data_and_recreates_tables_with_fresh(): void
    {
        $this->migrateOk();
        $categoryId = $this->insertCategory('PHP');
        $articleId = $this->insertArticle();
        $this->pdo()->exec("INSERT INTO article_category (article_id, category_id, published_at) VALUES ($articleId, $categoryId, '2024-01-02 03:04:05')");
        $this->pdo()->exec(
            "INSERT INTO images (model_type, model_id, variant, path, width, height)
             VALUES ('article', $articleId, 'desktop.modern', 'a.webp', 10, 10)",
        );
        $this->pdo()->exec("INSERT INTO scheduled_commands (name, last_run_at) VALUES ('job', '2024-01-02 03:04:05')");

        $result = $this->runConsole('migrate:fresh');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame('', $result->stderr);
        foreach (self::TABLES as $table) {
            $this->assertSame(0, $this->countRows($table), "$table must be empty after migrate:fresh");
        }
    }

    #[Test]
    public function it_runs_fresh_on_an_empty_database(): void
    {
        $result = $this->runConsole('migrate:fresh');

        $this->assertSame(0, $result->exitCode, $result->stderr);
        $this->assertSame(self::TABLES, $this->tableNamesSorted(self::TABLES));
    }

    #[Test]
    public function it_runs_fresh_twice_in_a_row(): void
    {
        $this->migrateOk('migrate:fresh');

        $this->migrateOk('migrate:fresh');

        $this->assertSame(0, $this->countRows('articles'));
    }

    #[Test]
    public function it_leaves_foreign_tables_alone_on_plain_migrate(): void
    {
        $this->pdo()->exec('CREATE TABLE unrelated (id INT)');
        $this->pdo()->exec('INSERT INTO unrelated VALUES (1)');

        $this->migrateOk();

        $this->assertSame(1, $this->countRows('unrelated'));
    }

    #[Test]
    #[DataProvider('requiredVariables')]
    public function it_fails_with_one_stderr_line_when_an_env_variable_is_missing(string $variable): void
    {
        $result = $this->runMigrate(envRemovals: [$variable]);

        $this->assertSame(1, $result->exitCode);
        $this->assertSingleCleanErrorLine($result);
        $this->assertSame([], $this->tableNamesSorted(self::TABLES), 'nothing may be created');
    }

    #[Test]
    public function it_fails_with_one_stderr_line_when_the_database_is_down(): void
    {
        $result = $this->runMigrate(envOverrides: ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $this->assertSame(1, $result->exitCode);
        $this->assertSingleCleanErrorLine($result);
    }

    #[Test]
    public function it_fails_with_one_stderr_line_on_wrong_credentials(): void
    {
        $result = $this->runMigrate(envOverrides: ['DB_PASSWORD' => 'definitely-wrong-password']);

        $this->assertSame(1, $result->exitCode);
        $this->assertSingleCleanErrorLine($result);
    }

    #[Test]
    public function it_fails_with_one_stderr_line_when_the_database_does_not_exist(): void
    {
        $result = $this->runMigrate(envOverrides: ['DB_DATABASE' => 'blogy_no_such_db_' . bin2hex(random_bytes(3))]);

        $this->assertSame(1, $result->exitCode);
        $this->assertSingleCleanErrorLine($result);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function extraArguments(): array
    {
        return [
            'migrate with a word' => ['migrate', ['x']],
            'migrate with the old fresh flag' => ['migrate', ['--fresh']],
            'migrate with the old rollback flag' => ['migrate', ['--rollback']],
            'fresh with a typo' => ['migrate:fresh', ['typo']],
            'fresh with the rollback flag' => ['migrate:fresh', ['--rollback']],
            'rollback with a word' => ['migrate:rollback', ['x']],
            'rollback with the fresh flag' => ['migrate:rollback', ['--fresh']],
        ];
    }

    /**
     * @param string $commandName
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('extraArguments')]
    public function it_prints_a_usage_line_and_runs_nothing_when_a_command_gets_arguments(string $commandName, array $arguments): void
    {
        $this->migrateOk();
        $this->insertCategory('Kept');

        $result = $this->runConsole($commandName, $arguments);

        $this->assertSame(1, $result->exitCode);
        $this->assertSame('', $result->stdout);
        $this->assertSame("migrate: usage: php bin/console.php $commandName\n", $result->stderr);
        $this->assertSame(1, $this->countRows('categories'), 'nothing may be dropped or rolled back');
        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_reports_the_usage_line_without_opening_a_database_connection(): void
    {
        $result = $this->runConsole('migrate', ['x'], ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        $this->assertSame("migrate: usage: php bin/console.php migrate\n", $result->stderr);
    }

    #[Test]
    public function it_rejects_the_old_script_style_flags_as_unknown_commands(): void
    {
        $result = $this->runConsole('--fresh');

        $this->assertSame(1, $result->exitCode);
        $this->assertSame("console: unknown command --fresh\nrun \"list\" to see the commands\n", $result->stderr);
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
        $this->assertStringStartsWith('migrate: ', $result->stderr);
        $this->assertStringNotContainsString('definitely-wrong-password', $result->stderr);
    }

    /**
     * @param list<string> $expected
     * @return list<string>
     */
    private function tableNamesSorted(array $expected): array
    {
        $statement = $this->pdo()->prepare(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN (?, ?, ?, ?, ?)',
        );
        $statement->execute([$this->databaseName(), ...$expected]);
        $found = array_column($statement->fetchAll(), 'TABLE_NAME');
        $ordered = array_values(array_filter($expected, static fn(string $table): bool => in_array($table, $found, true)));

        return $ordered;
    }
}
