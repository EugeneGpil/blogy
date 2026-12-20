<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\Attributes\Test;

final class SchemaRepositoryTest extends DatabaseTestCase
{
    #[Test]
    public function it_executes_a_create_statement(): void
    {
        $this->schemaRepository()->execute('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');

        $this->assertTrue($this->tableExists('sample'));
    }

    #[Test]
    public function it_executes_a_statement_that_changes_rows(): void
    {
        $repository = $this->schemaRepository();
        $repository->execute('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');

        $repository->execute('INSERT INTO sample (id) VALUES (1), (2)');

        $this->assertSame(2, $this->countRows('sample'));
    }

    #[Test]
    public function it_lets_a_database_error_through(): void
    {
        $this->expectException(PDOException::class);

        $this->schemaRepository()->execute('CREATE TABL broken');
    }

    #[Test]
    public function it_drops_a_table(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');

        $this->schemaRepository()->dropTables(['sample']);

        $this->assertFalse($this->tableExists('sample'));
    }

    #[Test]
    public function it_drops_only_the_named_tables(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');
        $this->pdo()->exec('CREATE TABLE other (id INT NOT NULL) ENGINE=InnoDB');

        $this->schemaRepository()->dropTables(['sample']);

        $this->assertTrue($this->tableExists('other'));
    }

    #[Test]
    public function it_drops_a_table_that_holds_rows(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');
        $this->pdo()->exec('INSERT INTO sample (id) VALUES (1)');

        $this->schemaRepository()->dropTables(['sample']);

        $this->assertFalse($this->tableExists('sample'));
    }

    #[Test]
    public function it_drops_nothing_for_an_empty_list(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');

        $this->schemaRepository()->dropTables([]);

        $this->assertTrue($this->tableExists('sample'));
    }

    #[Test]
    public function it_drops_parent_and_child_tables_in_any_order(): void
    {
        $this->pdo()->exec('CREATE TABLE parent_table (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo()->exec('CREATE TABLE child_table (id INT NOT NULL, parent_id INT NOT NULL, FOREIGN KEY (parent_id) REFERENCES parent_table (id)) ENGINE=InnoDB');
        $repository = $this->schemaRepository();

        $repository->dropTables(['parent_table', 'child_table']);

        $this->assertFalse($this->tableExists('parent_table'));
        $this->assertFalse($this->tableExists('child_table'));
    }

    #[Test]
    public function it_drops_a_filled_schema_whatever_the_order_of_the_names(): void
    {
        $this->applyMigrations();
        $categoryId = $this->insertCategory('News');
        $articleId = $this->insertArticle();
        $this->pdo()->exec("INSERT INTO article_category (article_id, category_id, published_at) VALUES ($articleId, $categoryId, NOW())");
        $repository = $this->schemaRepository();
        $names = $repository->findTableNames();

        $repository->dropTables(array_reverse($names));

        $this->assertSame([], $this->tableNames());
    }

    #[Test]
    public function it_enables_foreign_key_checks_again_after_a_drop(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');

        $this->schemaRepository()->dropTables(['sample']);

        $this->assertSame(1, $this->foreignKeyChecks());
    }

    #[Test]
    public function it_enables_foreign_key_checks_again_after_a_failing_drop(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');

        try {
            $this->schemaRepository()->dropTables(['sample', 'bad name; DROP TABLE sample']);
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(1, $this->foreignKeyChecks());
    }

    #[Test]
    public function it_drops_nothing_when_one_name_in_the_list_is_invalid(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');
        $this->pdo()->exec('CREATE TABLE other (id INT NOT NULL) ENGINE=InnoDB');

        try {
            $this->schemaRepository()->dropTables(['sample', 'bad name', 'other']);
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->assertTrue($this->tableExists('sample'));
        $this->assertTrue($this->tableExists('other'));
        $this->assertSame(1, $this->foreignKeyChecks());
    }

    #[Test]
    public function it_lists_table_names_sorted_by_name(): void
    {
        $this->pdo()->exec('CREATE TABLE zeta (id INT NOT NULL) ENGINE=InnoDB');
        $this->pdo()->exec('CREATE TABLE alpha (id INT NOT NULL) ENGINE=InnoDB');
        $this->pdo()->exec('CREATE TABLE mid (id INT NOT NULL) ENGINE=InnoDB');

        $this->assertSame(['alpha', 'mid', 'zeta'], $this->schemaRepository()->findTableNames());
    }

    #[Test]
    public function it_ignores_a_table_that_is_already_missing_when_dropping(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');

        $this->schemaRepository()->dropTables(['sample', 'never_existed']);

        $this->assertFalse($this->tableExists('sample'));
    }

    #[Test]
    public function it_treats_a_table_name_with_a_second_statement_as_data(): void
    {
        $this->pdo()->exec('CREATE TABLE victim (id INT NOT NULL) ENGINE=InnoDB');

        $this->expectException(InvalidArgumentException::class);
        try {
            $this->schemaRepository()->dropTables(['missing; DROP TABLE victim']);
        } finally {
            $this->assertTrue($this->tableExists('victim'));
        }
    }

    #[Test]
    public function it_rejects_a_name_with_a_backtick(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');

        $this->expectException(InvalidArgumentException::class);

        $this->schemaRepository()->dropTables(['sample', 'bad`name']);
    }

    #[Test]
    public function it_drops_the_tracking_table(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();

        $repository->dropTables(['migrations']);

        $this->assertFalse($this->tableExists('migrations'));
    }

    #[Test]
    public function it_lists_no_tables_in_an_empty_database(): void
    {
        $this->assertSame([], $this->schemaRepository()->findTableNames());
    }

    #[Test]
    public function it_lists_every_table_of_the_database_including_unknown_ones(): void
    {
        $this->applyMigrations();
        $this->pdo()->exec('CREATE TABLE stranger (id INT NOT NULL) ENGINE=InnoDB');

        $names = $this->schemaRepository()->findTableNames();

        $this->assertEqualsCanonicalizing($this->tableNames(), $names);
        $this->assertContains('stranger', $names);
        $this->assertContains('migrations', $names);
    }

    #[Test]
    public function it_lists_base_tables_only_not_views(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');
        $this->pdo()->exec('CREATE VIEW sample_view AS SELECT id FROM sample');

        $names = $this->schemaRepository()->findTableNames();

        $this->assertSame(['sample'], $names);
    }

    #[Test]
    public function it_lists_the_tables_of_the_connected_database_only(): void
    {
        $this->pdo()->exec('CREATE TABLE sample (id INT NOT NULL) ENGINE=InnoDB');
        $foreignDatabase = $this->databaseName() . '_x';
        $this->serverPdo()->exec("CREATE DATABASE `$foreignDatabase`");
        try {
            $this->serverPdo()->exec("CREATE TABLE `$foreignDatabase`.foreign_one (id INT NOT NULL)");

            $names = $this->schemaRepository()->findTableNames();
        } finally {
            $this->serverPdo()->exec("DROP DATABASE `$foreignDatabase`");
        }

        $this->assertSame(['sample'], $names);
    }

    #[Test]
    public function it_lists_every_table_of_the_real_schema_after_all_migrations(): void
    {
        $this->applyMigrations();

        $names = $this->schemaRepository()->findTableNames();

        $this->assertEqualsCanonicalizing([...self::TABLES, 'migrations'], $names);
    }

    #[Test]
    public function it_creates_the_tracking_table_once_and_keeps_its_rows(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();
        $repository->recordApplied('0001_a.sql', 1);

        $repository->ensureMigrationsTable();

        $this->assertSame(['0001_a.sql'], $repository->findAppliedNames());
    }

    #[Test]
    public function it_gives_the_tracking_table_a_case_sensitive_name_and_a_batch_index(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();

        $repository->recordApplied('0001_a.sql', 1);
        $repository->recordApplied('0001_A.sql', 1);

        $this->assertSame(['0001_A.sql', '0001_a.sql'], $repository->findAppliedNames());
        $statement = $this->pdo()->query(
            "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'migrations' AND INDEX_NAME = 'idx_migrations_batch'",
        );
        $this->assertSame(1, (int)$statement->fetchColumn());
    }

    #[Test]
    public function it_finds_no_applied_names_on_a_fresh_tracking_table(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();

        $this->assertSame([], $repository->findAppliedNames());
    }

    #[Test]
    public function it_returns_applied_names_sorted_by_name(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();
        $repository->recordApplied('0003_c.sql', 2);
        $repository->recordApplied('0001_a.sql', 1);
        $repository->recordApplied('0002_b.sql', 2);

        $this->assertSame(['0001_a.sql', '0002_b.sql', '0003_c.sql'], $repository->findAppliedNames());
    }

    #[Test]
    public function it_refuses_to_record_the_same_name_twice(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();
        $repository->recordApplied('0001_a.sql', 1);

        $this->expectException(PDOException::class);

        $repository->recordApplied('0001_a.sql', 2);
    }

    #[Test]
    public function it_stores_the_name_as_data_not_as_sql(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();
        $hostile = "0001_a'); DROP TABLE migrations; --.sql";

        $repository->recordApplied($hostile, 1);

        $this->assertSame([$hostile], $repository->findAppliedNames());
    }

    #[Test]
    public function it_starts_batch_numbers_at_one_and_goes_one_past_the_highest(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();
        $this->assertSame(1, $repository->nextBatchNumber());

        $repository->recordApplied('0001_a.sql', 1);
        $repository->recordApplied('0002_b.sql', 4);

        $this->assertSame(5, $repository->nextBatchNumber());
    }

    #[Test]
    public function it_finds_the_names_of_the_highest_batch_newest_name_first(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();
        $repository->recordApplied('0001_a.sql', 1);
        $repository->recordApplied('0002_b.sql', 2);
        $repository->recordApplied('0003_c.sql', 2);

        $this->assertSame(['0003_c.sql', '0002_b.sql'], $repository->findLastBatchNames());
    }

    #[Test]
    public function it_finds_no_last_batch_names_when_nothing_is_applied(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();

        $this->assertSame([], $repository->findLastBatchNames());
    }

    #[Test]
    public function it_deletes_one_applied_name_and_ignores_an_unknown_one(): void
    {
        $repository = $this->schemaRepository();
        $repository->ensureMigrationsTable();
        $repository->recordApplied('0001_a.sql', 1);
        $repository->recordApplied('0002_b.sql', 1);

        $repository->deleteApplied('0002_b.sql');
        $repository->deleteApplied('9999_unknown.sql');

        $this->assertSame(['0001_a.sql'], $repository->findAppliedNames());
    }

    #[Test]
    public function it_grants_the_lock_and_refuses_it_while_another_connection_holds_it(): void
    {
        $holder = $this->holdMigrationLockElsewhere();
        $repository = $this->schemaRepository();

        $this->assertFalse($repository->tryAcquireLock(1));
        $this->assertNotNull($holder);
    }

    #[Test]
    public function it_grants_a_free_lock_and_frees_it_on_release(): void
    {
        $repository = $this->schemaRepository();

        $this->assertTrue($repository->tryAcquireLock(1));
        $this->assertFalse($this->isMigrationLockFree());

        $repository->releaseLock();

        $this->assertTrue($this->isMigrationLockFree());
    }

    private function foreignKeyChecks(): int
    {
        return (int)$this->pdo()->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn();
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->pdo()->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $statement->execute([$table]);

        return (int)$statement->fetchColumn() === 1;
    }
}
