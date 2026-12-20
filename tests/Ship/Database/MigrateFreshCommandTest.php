<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Console\Input;
use App\Ship\Database\MigrationFile;
use App\Ship\Database\MigrateFreshCommand;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class MigrateFreshCommandTest extends DatabaseTestCase
{
    #[Test]
    public function it_is_named_migrate_fresh(): void
    {
        $this->assertSame('migrate:fresh', MigrateFreshCommand::NAME);
    }

    #[Test]
    public function it_prints_a_dropped_line_per_existing_table_and_then_the_migrated_lines(): void
    {
        $this->migrateOk();
        $this->pdo()->exec('CREATE TABLE stranger (id INT NOT NULL)');

        $result = $this->command()->run(new Input('migrate:fresh', []));

        $expectedDropped = [
            'dropped article_category',
            'dropped images',
            'dropped articles',
            'dropped categories',
            'dropped scheduled_commands',
            'dropped migrations',
            'dropped stranger',
        ];
        $droppedCount = count($expectedDropped);
        $this->assertEqualsCanonicalizing($expectedDropped, array_slice($result->outputLines, 0, $droppedCount));
        $this->assertSame('migrated 0001_create_tables.sql', $result->outputLines[$droppedCount]);
        $this->assertCount($droppedCount + 1, $result->outputLines);
        $this->assertSame([], $result->errorLines);
    }

    #[Test]
    public function it_prints_only_the_migrated_line_on_an_empty_database(): void
    {
        $result = $this->command()->run(new Input('migrate:fresh', []));

        $this->assertSame(['migrated 0001_create_tables.sql'], $result->outputLines);
    }

    #[Test]
    public function it_empties_the_data_and_records_the_migration_at_batch_one(): void
    {
        $this->migrateOk();
        $categoryId = $this->insertCategory('Gone');
        $articleId = $this->insertArticle();
        $this->pdo()->exec("INSERT INTO article_category (article_id, category_id, published_at) VALUES ($articleId, $categoryId, NOW())");
        $this->pdo()->exec("INSERT INTO scheduled_commands (name, last_run_at) VALUES ('x', NOW())");

        $this->command()->run(new Input('migrate:fresh', []));

        foreach (self::TABLES as $table) {
            $this->assertSame(0, $this->countRows($table), "$table must be empty");
        }
        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_works_on_an_empty_database(): void
    {
        $result = $this->command()->run(new Input('migrate:fresh', []));

        $this->assertSame(0, $result->exitCode());
        $this->assertTrue($this->hasTable('articles'));
    }

    #[Test]
    public function it_forgets_applied_migrations_including_later_batches(): void
    {
        $this->migrateOk();
        $extra = $this->migrationFile('0002_extra.sql', 'CREATE TABLE extra (id INT NOT NULL)');
        $this->applyMigrations([...$this->migrationFiles(), $extra]);

        $this->command()->run(new Input('migrate:fresh', []));

        $this->assertSame(['0001_create_tables.sql' => 1], $this->appliedBatches());
    }

    #[Test]
    public function it_resets_auto_increment_counters(): void
    {
        $this->migrateOk();
        $this->insertCategory('News');
        $this->insertCategory('Tech');

        $this->command()->run(new Input('migrate:fresh', []));

        $this->assertSame(1, $this->insertCategory('Again'));
    }

    #[Test]
    public function it_drops_a_foreign_key_pair_that_the_migrations_do_not_know(): void
    {
        $this->pdo()->exec('CREATE TABLE zzz_parent (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo()->exec('CREATE TABLE aaa_child (id INT NOT NULL, parent_id INT NOT NULL, FOREIGN KEY (parent_id) REFERENCES zzz_parent (id)) ENGINE=InnoDB');

        $result = $this->command()->run(new Input('migrate:fresh', []));

        $this->assertFalse($this->hasTable('zzz_parent'));
        $this->assertFalse($this->hasTable('aaa_child'));
        $this->assertContains('dropped zzz_parent', $result->outputLines);
        $this->assertContains('dropped aaa_child', $result->outputLines);
    }

    #[Test]
    public function it_leaves_foreign_key_checks_enabled(): void
    {
        $this->migrateOk();

        $this->command()->run(new Input('migrate:fresh', []));

        $this->assertSame(1, (int)$this->pdo()->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn());
    }

    #[Test]
    public function it_releases_the_lock_after_a_success(): void
    {
        $this->command()->run(new Input('migrate:fresh', []));

        $this->assertTrue($this->isMigrationLockFree());
    }

    #[Test]
    public function it_releases_the_lock_after_a_failure(): void
    {
        try {
            $this->commandFor([$this->migrationFile('0001_broken.sql', 'CREATE TABLE a (id NOPE)')])->run(new Input('migrate:fresh', []));
            throw new \LogicException('expected a RuntimeException: a broken file must fail the run');
        } catch (RuntimeException) {
        }

        $this->assertTrue($this->isMigrationLockFree());
    }

    #[Test]
    public function it_drops_nothing_while_another_migrate_holds_the_lock(): void
    {
        $this->migrateOk();
        $this->insertCategory('Kept');
        $holder = $this->holdMigrationLockElsewhere();

        try {
            $this->command()->run(new Input('migrate:fresh', []));
            throw new \LogicException('expected a RuntimeException: a held lock must stop the rebuild');
        } catch (RuntimeException $e) {
            $this->assertSame('another migrate is running', $e->getMessage());
        }

        foreach (self::TABLES as $table) {
            $this->assertTrue($this->hasTable($table), "$table must be intact");
        }
        $this->assertSame(1, $this->countRows('categories'));
        $this->assertNotNull($holder);
    }

    private function command(): MigrateFreshCommand
    {
        return $this->container()->get(MigrateFreshCommand::class);
    }

    /**
     * @param list<MigrationFile> $files
     */
    private function commandFor(array $files): MigrateFreshCommand
    {
        return $this->containerWithMigrations($files)->get(MigrateFreshCommand::class);
    }
}