<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Console\Input;
use App\Ship\Database\MigrateCommand;
use App\Ship\Database\MigrateRollbackCommand;
use App\Ship\Database\MigrationFile;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class MigrateRollbackCommandTest extends DatabaseTestCase
{
    #[Test]
    public function it_is_named_migrate_rollback(): void
    {
        $this->assertSame('migrate:rollback', MigrateRollbackCommand::NAME);
    }

    #[Test]
    public function it_rolls_back_the_last_batch_and_reports_each_file(): void
    {
        $this->migrateOk();

        $result = $this->command()->run(new Input('migrate:rollback', []));

        $this->assertSame(['rolled back 0001_create_tables.sql'], $result->outputLines);
        $this->assertSame([], $result->errorLines);
        $this->assertSame(['migrations'], $this->tableNames());
    }

    #[Test]
    public function it_reports_nothing_to_roll_back_when_nothing_is_applied(): void
    {
        $result = $this->command()->run(new Input('migrate:rollback', []));

        $this->assertSame(['nothing to roll back'], $result->outputLines);
        $this->assertSame(0, $result->exitCode());
    }

    #[Test]
    public function it_reports_nothing_to_roll_back_the_second_time(): void
    {
        $this->migrateOk();
        $this->command()->run(new Input('migrate:rollback', []));

        $result = $this->command()->run(new Input('migrate:rollback', []));

        $this->assertSame(['nothing to roll back'], $result->outputLines);
    }

    #[Test]
    public function it_empties_the_data_with_the_tables(): void
    {
        $this->migrateOk();
        $this->insertCategory('News');

        $this->command()->run(new Input('migrate:rollback', []));

        $this->assertFalse($this->hasTable('categories'));
    }

    #[Test]
    public function it_leaves_a_foreign_table_alone(): void
    {
        $this->migrateOk();
        $this->pdo()->exec('CREATE TABLE stranger (id INT NOT NULL)');

        $this->command()->run(new Input('migrate:rollback', []));

        $this->assertTrue($this->hasTable('stranger'));
    }

    #[Test]
    public function it_releases_the_lock_after_a_success(): void
    {
        $this->command()->run(new Input('migrate:rollback', []));

        $this->assertTrue($this->isMigrationLockFree());
    }

    #[Test]
    public function it_releases_the_lock_after_a_failure(): void
    {
        $this->migrateOk();

        try {
            $this->commandFor([$this->migrationFile('0002_other.sql', 'CREATE TABLE other (id INT NOT NULL)')])->run(new Input('migrate:rollback', []));
            throw new \LogicException('expected a RuntimeException: a missing file must fail the run');
        } catch (RuntimeException) {
        }

        $this->assertTrue($this->isMigrationLockFree());
    }

    #[Test]
    public function it_refuses_to_run_while_another_migrate_holds_the_lock(): void
    {
        $this->migrateOk();
        $holder = $this->holdMigrationLockElsewhere();

        try {
            $this->command()->run(new Input('migrate:rollback', []));
            throw new \LogicException('expected a RuntimeException: a held lock must stop the run');
        } catch (RuntimeException $e) {
            $this->assertSame('another migrate is running', $e->getMessage());
        }

        $this->assertTrue($this->hasTable('articles'));
        $this->assertSame(1, $this->countRows('migrations'));
        $this->assertMigrationLockHeldBy($holder);
    }

    #[Test]
    public function it_rolls_back_the_last_batch_newest_name_first_and_leaves_earlier_batches(): void
    {
        $files = $this->threeFiles();
        $this->applyMigrations([$files[0]]);
        $this->applyMigrations($files);

        $lines = $this->rollBackFiles($files);

        $this->assertSame(['rolled back 0003_c.sql', 'rolled back 0002_b.sql'], $lines);
        $this->assertSame(['0001_a.sql' => 1], $this->appliedBatches());
        $this->assertTrue($this->hasTable('a'));
        $this->assertFalse($this->hasTable('b'));
        $this->assertFalse($this->hasTable('c'));
    }

    #[Test]
    public function it_rolls_back_the_next_batch_on_the_next_call_and_nothing_on_the_third(): void
    {
        $files = $this->threeFiles();
        $this->applyMigrations([$files[0]]);
        $this->applyMigrations($files);
        $this->rollBackFiles($files);

        $second = $this->rollBackFiles($files);
        $third = $this->rollBackFiles($files);

        $this->assertSame(['rolled back 0001_a.sql'], $second);
        $this->assertSame(['nothing to roll back'], $third);
        $this->assertFalse($this->hasTable('a'));
        $this->assertTrue($this->hasTable('migrations'));
        $this->assertSame(0, $this->countRows('migrations'));
    }

    #[Test]
    public function it_creates_the_tracking_table_on_a_database_without_it(): void
    {
        $this->command()->run(new Input('migrate:rollback', []));

        $this->assertTrue($this->hasTable('migrations'));
    }

    #[Test]
    public function it_lets_migrate_reapply_everything_at_batch_one_after_a_full_rollback(): void
    {
        $this->applyMigrations();
        $this->command()->run(new Input('migrate:rollback', []));

        $lines = $this->commandForReal()->run(new Input('migrate', []))->outputLines;

        $this->assertSame(['migrated 0001_create_tables.sql'], $lines);
        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
        $this->assertTrue($this->hasTable('articles'));
    }

    #[Test]
    public function it_drops_the_five_tables_and_keeps_only_the_tracking_table(): void
    {
        $this->applyMigrations();
        $categoryId = $this->insertCategory('News');
        $articleId = $this->insertArticle();
        $this->pdo()->exec("INSERT INTO article_category (article_id, category_id, published_at) VALUES ($articleId, $categoryId, NOW())");

        $this->command()->run(new Input('migrate:rollback', []));

        $this->assertSame(['migrations'], $this->tableNames());
    }

    #[Test]
    public function it_runs_the_real_down_statements_on_an_already_empty_database(): void
    {
        $files = $this->migrationFiles();
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();

        foreach (array_filter(array_map('trim', explode(';', $files[0]->downSql))) as $statement) {
            $repository->execute($statement);
        }

        $this->assertSame(['migrations'], $this->tableNames());
    }

    #[Test]
    public function it_stops_at_a_failing_down_statement_and_keeps_the_failing_row(): void
    {
        $first = $this->migrationFile('0001_a.sql', 'CREATE TABLE a (id INT NOT NULL)', 'DROP TABLE a');
        $second = $this->migrationFile(
            '0002_b.sql',
            'CREATE TABLE b (id INT NOT NULL)',
            'DROP TABLE b; DROP TABLE this_table_does_not_exist; DROP TABLE a',
        );
        $third = $this->migrationFile('0003_c.sql', 'CREATE TABLE c (id INT NOT NULL)', 'DROP TABLE c');
        $files = [$first, $second, $third];
        $this->applyMigrations($files);

        try {
            $this->rollBackFiles($files);
            throw new \LogicException('expected a RuntimeException: a failing down statement must fail the run');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0002_b.sql', $e->getMessage());
        }

        $this->assertFalse($this->hasTable('c'), 'the newer file was rolled back before the failure');
        $this->assertFalse($this->hasTable('b'), 'the first statement of the failing file stays');
        $this->assertTrue($this->hasTable('a'), 'statements after the failing one and later files do not run');
        $this->assertSame(['0001_a.sql' => 1, '0002_b.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_runs_nothing_when_a_name_of_the_last_batch_has_no_file(): void
    {
        $files = $this->threeFiles();
        $this->applyMigrations($files);

        try {
            $this->rollBackFiles([$files[0], $files[2]]);
            throw new \LogicException('expected a RuntimeException: a missing file must be reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0002_b.sql', $e->getMessage());
            $this->assertStringContainsString('missing', $e->getMessage());
        }

        $this->assertTrue($this->hasTable('a'));
        $this->assertTrue($this->hasTable('b'));
        $this->assertTrue($this->hasTable('c'));
        $this->assertSame(3, $this->countRows('migrations'));
    }

    #[Test]
    public function it_ignores_a_missing_file_of_an_older_batch(): void
    {
        $files = $this->threeFiles();
        $this->applyMigrations([$files[0]]);
        $this->applyMigrations($files);

        $lines = $this->rollBackFiles([$files[1], $files[2]]);

        $this->assertSame(['rolled back 0003_c.sql', 'rolled back 0002_b.sql'], $lines);
    }

    private function command(): MigrateRollbackCommand
    {
        return $this->container()->get(MigrateRollbackCommand::class);
    }

    /**
     * @param list<MigrationFile> $files
     */
    private function commandFor(array $files): MigrateRollbackCommand
    {
        return $this->containerWithMigrations($files)->get(MigrateRollbackCommand::class);
    }

    /**
     * @param list<MigrationFile> $files
     * @return list<string>
     */
    private function rollBackFiles(array $files): array
    {
        return $this->commandFor($files)->run(new Input('migrate:rollback', []))->outputLines;
    }

    private function commandForReal(): MigrateCommand
    {
        return $this->container()->get(MigrateCommand::class);
    }

    /**
     * @return list<MigrationFile>
     */
    private function threeFiles(): array
    {
        return [
            $this->migrationFile('0001_a.sql', 'CREATE TABLE a (id INT NOT NULL)', 'DROP TABLE a'),
            $this->migrationFile('0002_b.sql', 'CREATE TABLE b (id INT NOT NULL)', 'DROP TABLE b'),
            $this->migrationFile('0003_c.sql', 'CREATE TABLE c (id INT NOT NULL)', 'DROP TABLE c'),
        ];
    }
}
