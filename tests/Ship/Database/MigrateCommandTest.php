<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Console\Input;
use App\Ship\Database\MigrateCommand;
use App\Ship\Database\MigrationFile;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class MigrateCommandTest extends DatabaseTestCase
{
    #[Test]
    public function it_is_named_migrate(): void
    {
        $this->assertSame('migrate', MigrateCommand::NAME);
    }

    #[Test]
    public function it_applies_the_migrations_and_reports_each_one(): void
    {
        $result = $this->command()->run(new Input('migrate', []));

        $this->assertSame(['migrated 0001_create_tables.sql'], $result->outputLines);
        $this->assertSame([], $result->errorLines);
        foreach (self::TABLES as $table) {
            $this->assertTrue($this->hasTable($table), "$table must exist");
        }
    }

    #[Test]
    public function it_reports_nothing_to_migrate_the_second_time(): void
    {
        $this->command()->run(new Input('migrate', []));
        $this->insertCategory('News');
        $this->insertArticle();

        $result = $this->command()->run(new Input('migrate', []));

        $this->assertSame(['nothing to migrate'], $result->outputLines);
        $this->assertSame(0, $result->exitCode());
        $this->assertSame(1, $this->countRows('categories'));
        $this->assertSame(1, $this->countRows('articles'));
    }

    #[Test]
    public function it_applies_only_a_new_file_and_keeps_the_rows(): void
    {
        $this->command()->run(new Input('migrate', []));
        $this->insertCategory('News');
        $extra = $this->migrationFile('0002_extra.sql', 'CREATE TABLE extra (id INT NOT NULL)');

        $result = $this->commandFor([...$this->migrationFiles(), $extra])->run(new Input('migrate', []));

        $this->assertSame(['migrated 0002_extra.sql'], $result->outputLines);
        $this->assertSame(1, $this->countRows('categories'));
        $this->assertSame(['0001_create_tables.sql' => 1, '0002_extra.sql' => 2], $this->appliedBatches());
    }

    #[Test]
    public function it_releases_the_lock_after_a_success(): void
    {
        $this->command()->run(new Input('migrate', []));

        $this->assertTrue($this->isMigrationLockFree());
    }

    #[Test]
    public function it_releases_the_lock_after_a_failure(): void
    {
        try {
            $this->commandFor([$this->migrationFile('0001_broken.sql', 'CREATE TABLE a (id NOPE)')])->run(new Input('migrate', []));
            throw new \LogicException('expected a RuntimeException: a broken file must fail the run');
        } catch (RuntimeException) {
        }

        $this->assertTrue($this->isMigrationLockFree());
    }

    #[Test]
    public function it_refuses_to_run_while_another_migrate_holds_the_lock(): void
    {
        $holder = $this->holdMigrationLockElsewhere();

        try {
            $this->command()->run(new Input('migrate', []));
            throw new \LogicException('expected a RuntimeException: a held lock must stop the run');
        } catch (RuntimeException $e) {
            $this->assertSame('another migrate is running', $e->getMessage());
        }

        $this->assertFalse($this->hasTable('categories'));
        $this->assertMigrationLockHeldBy($holder);
    }

    #[Test]
    public function it_records_the_batch_and_the_tracking_table(): void
    {
        $this->command()->run(new Input('migrate', []));

        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
        $this->assertTrue($this->hasTable('migrations'));
    }

    #[Test]
    public function it_gives_files_applied_in_one_run_the_same_batch(): void
    {
        [$first, $second, $third] = $this->threeFiles();
        $this->applyMigrations([$first]);

        $lines = $this->migrateFiles([$first, $second, $third]);

        $this->assertSame(['migrated 0002_b.sql', 'migrated 0003_c.sql'], $lines);
        $this->assertSame(['0001_a.sql' => 1, '0002_b.sql' => 2, '0003_c.sql' => 2], $this->appliedBatches());
    }

    #[Test]
    public function it_reports_names_in_the_order_of_the_given_files(): void
    {
        $lines = $this->migrateFiles($this->threeFiles());

        $this->assertSame(['migrated 0001_a.sql', 'migrated 0002_b.sql', 'migrated 0003_c.sql'], $lines);
    }

    #[Test]
    public function it_does_not_consume_a_batch_number_when_nothing_is_pending(): void
    {
        [$first, $second] = $this->threeFiles();
        $this->migrateFiles([$first]);
        $this->migrateFiles([$first]);
        $this->migrateFiles([$first]);

        $this->migrateFiles([$first, $second]);

        $this->assertSame(['0001_a.sql' => 1, '0002_b.sql' => 2], $this->appliedBatches());
    }

    #[Test]
    public function it_runs_an_unapplied_file_that_sorts_before_an_applied_one(): void
    {
        [$early, $late] = $this->threeFiles();
        $this->applyMigrations([$late]);

        $lines = $this->migrateFiles([$early, $late]);

        $this->assertSame(['migrated 0001_a.sql'], $lines);
        $this->assertTrue($this->hasTable('a'));
    }

    #[Test]
    public function it_fails_when_an_applied_migration_has_no_file(): void
    {
        [$first, $second] = $this->threeFiles();
        $this->applyMigrations([$first, $second]);

        try {
            $this->migrateFiles([$first]);
            throw new \LogicException('expected a RuntimeException: a missing file must be reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0002_b.sql', $e->getMessage());
            $this->assertStringContainsString('missing', $e->getMessage());
        }
    }

    #[Test]
    public function it_runs_nothing_when_an_applied_migration_has_no_file(): void
    {
        [$first, $second, $pending] = $this->threeFiles();
        $this->applyMigrations([$first, $second]);

        try {
            $this->migrateFiles([$first, $pending]);
        } catch (RuntimeException) {
        }

        $this->assertFalse($this->hasTable('c'));
    }

    #[Test]
    public function it_stops_at_a_failing_statement_without_recording_the_file(): void
    {
        $good = $this->migrationFile('0001_a.sql', 'CREATE TABLE a (id INT NOT NULL)');
        $broken = $this->migrationFile(
            '0002_broken.sql',
            'CREATE TABLE b1 (id INT NOT NULL); CREATE TABLE b2 (id NOPE); CREATE TABLE b3 (id INT NOT NULL)',
        );
        $later = $this->migrationFile('0003_later.sql', 'CREATE TABLE c (id INT NOT NULL)');

        try {
            $this->migrateFiles([$good, $broken, $later]);
            throw new \LogicException('expected a RuntimeException: a broken statement must fail the run');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0002_broken.sql', $e->getMessage());
        }

        $this->assertTrue($this->hasTable('b1'), 'the effect of the first statement stays');
        $this->assertFalse($this->hasTable('b3'), 'statements after the failing one do not run');
        $this->assertFalse($this->hasTable('c'), 'later files do not run');
        $this->assertSame(['0001_a.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_applies_a_broken_file_again_after_it_was_fixed(): void
    {
        try {
            $this->migrateFiles([$this->migrationFile('0001_x.sql', 'CREATE TABLE x (id NOPE)')]);
        } catch (RuntimeException) {
        }

        $this->migrateFiles([$this->migrationFile('0001_x.sql', 'CREATE TABLE x (id INT NOT NULL)')]);

        $this->assertTrue($this->hasTable('x'));
        $this->assertSame(['0001_x.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_records_the_first_file_on_an_old_database_that_already_has_the_tables(): void
    {
        $first = $this->migrationFiles()[0];
        foreach (array_filter(array_map('trim', explode(';', $first->upSql))) as $statement) {
            $this->pdo()->exec($statement);
        }
        $this->insertCategory('Kept');

        $result = $this->command()->run(new Input('migrate', []));

        $this->assertSame(['migrated 0001_create_tables.sql'], $result->outputLines);
        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
        $this->assertSame(1, $this->countRows('categories'));
    }

    private function command(): MigrateCommand
    {
        return $this->container()->get(MigrateCommand::class);
    }

    /**
     * @param list<MigrationFile> $files
     */
    private function commandFor(array $files): MigrateCommand
    {
        return $this->containerWithMigrations($files)->get(MigrateCommand::class);
    }

    /**
     * @param list<MigrationFile> $files
     * @return list<string>
     */
    private function migrateFiles(array $files): array
    {
        return $this->commandFor($files)->run(new Input('migrate', []))->outputLines;
    }

    /**
     * @return list<MigrationFile>
     */
    private function threeFiles(): array
    {
        return [
            $this->migrationFile('0001_a.sql', 'CREATE TABLE a (id INT NOT NULL)'),
            $this->migrationFile('0002_b.sql', 'CREATE TABLE b (id INT NOT NULL)'),
            $this->migrationFile('0003_c.sql', 'CREATE TABLE c (id INT NOT NULL)'),
        ];
    }
}
