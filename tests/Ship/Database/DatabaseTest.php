<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Database\Database;
use App\Ship\Database\RecordingQueryLog;
use PDOException;
use PHPUnit\Framework\Attributes\Test;

final class DatabaseTest extends DatabaseTestCase
{
    private RecordingQueryLog $log;
    private Database $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec('CREATE TABLE items (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NULL, flag TINYINT(1) NULL)');
        $this->log = new RecordingQueryLog();
        $this->database = new Database($this->pdo(), $this->log);
    }

    #[Test]
    public function it_fetches_all_rows_as_assoc_arrays(): void
    {
        $this->seed(['a', 'b']);

        $rows = $this->database->fetchAll('SELECT id, name FROM items ORDER BY id');

        $this->assertSame([['id' => 1, 'name' => 'a'], ['id' => 2, 'name' => 'b']], $rows);
    }

    #[Test]
    public function it_returns_an_empty_list_when_nothing_matches(): void
    {
        $this->assertSame([], $this->database->fetchAll('SELECT id FROM items'));
    }

    #[Test]
    public function it_binds_ints_in_limit_and_offset(): void
    {
        $this->seed(['a', 'b', 'c', 'd']);

        $rows = $this->database->fetchAll('SELECT name FROM items ORDER BY id LIMIT ? OFFSET ?', [2, 1]);

        $this->assertSame([['name' => 'b'], ['name' => 'c']], $rows);
    }

    #[Test]
    public function it_fetches_one_row_or_null(): void
    {
        $this->seed(['a']);

        $this->assertSame(['name' => 'a'], $this->database->fetchOne('SELECT name FROM items WHERE id = ?', [1]));
        $this->assertNull($this->database->fetchOne('SELECT name FROM items WHERE id = ?', [99]));
    }

    #[Test]
    public function it_fetches_the_first_column_of_the_first_row(): void
    {
        $this->seed(['a', 'b']);

        $this->assertSame('a', $this->database->fetchColumn('SELECT name FROM items ORDER BY id'));
        $this->assertSame(2, $this->database->fetchColumn('SELECT COUNT(*) FROM items'));
    }

    #[Test]
    public function it_returns_null_from_fetch_column_when_no_row(): void
    {
        $this->assertNull($this->database->fetchColumn('SELECT name FROM items WHERE id = ?', [1]));
    }

    #[Test]
    public function it_returns_the_affected_rows_of_an_execute(): void
    {
        $this->seed(['a', 'b', 'c']);

        $affected = $this->database->execute('UPDATE items SET flag = ? WHERE id > ?', [true, 1]);

        $this->assertSame(2, $affected);
    }

    #[Test]
    public function it_stores_null_and_bool_params(): void
    {
        $this->database->execute('INSERT INTO items (name, flag) VALUES (?, ?)', [null, true]);
        $this->database->execute('INSERT INTO items (name, flag) VALUES (?, ?)', ['x', false]);

        $this->assertSame(
            [['name' => null, 'flag' => 1], ['name' => 'x', 'flag' => 0]],
            $this->database->fetchAll('SELECT name, flag FROM items ORDER BY id'),
        );
    }

    #[Test]
    public function it_treats_an_injection_string_as_a_value(): void
    {
        $this->seed(['a', 'b']);

        $rows = $this->database->fetchAll('SELECT id FROM items WHERE name = ?', ['1 OR 1=1']);

        $this->assertSame([], $rows);
        $this->assertSame(2, $this->countRows('items'));
    }

    #[Test]
    public function it_lets_a_pdo_exception_propagate_and_still_logs_the_query(): void
    {
        try {
            $this->database->fetchAll('SELECT * FROM missing_table');
            $this->fail('a PDOException must propagate');
        } catch (PDOException) {
        }

        $entries = $this->log->entries();
        $this->assertCount(1, $entries);
        $this->assertSame('SELECT * FROM missing_table', $entries[0]->sql);
        $this->assertSame(0, $entries[0]->rowCount);
    }

    #[Test]
    public function it_logs_sql_params_and_caller(): void
    {
        $this->seed(['a']);
        $this->log = new RecordingQueryLog();
        $database = new Database($this->pdo(), $this->log);

        $database->fetchAll('SELECT name FROM items WHERE id = ?', [1]);

        $entry = $this->log->entries()[0];
        $this->assertSame('SELECT name FROM items WHERE id = ?', $entry->sql);
        $this->assertSame([1], $entry->params);
        $this->assertGreaterThanOrEqual(0.0, $entry->milliseconds);
        $this->assertStringEndsWith('DatabaseTest::it_logs_sql_params_and_caller', $entry->caller);
    }

    #[Test]
    public function it_logs_row_counts_per_method(): void
    {
        $this->seed(['a', 'b']);
        $database = new Database($this->pdo(), $this->log);

        $database->fetchAll('SELECT id FROM items');
        $database->fetchOne('SELECT id FROM items WHERE id = 1');
        $database->fetchOne('SELECT id FROM items WHERE id = 99');
        $database->fetchColumn('SELECT NULL');
        $database->fetchColumn('SELECT id FROM items WHERE id = 99');
        $database->execute('UPDATE items SET flag = 1');

        $counts = array_map(static fn($entry): int => $entry->rowCount, $this->log->entries());
        $this->assertSame([2, 1, 0, 1, 0, 2], $counts);
    }

    #[Test]
    public function it_logs_two_queries_in_order_and_the_same_query_twice(): void
    {
        $this->database->fetchAll('SELECT 1');
        $this->database->fetchAll('SELECT 2');
        $this->database->fetchAll('SELECT 2');

        $sqls = array_map(static fn($entry): string => $entry->sql, $this->log->entries());
        $this->assertSame(['SELECT 1', 'SELECT 2', 'SELECT 2'], $sqls);
    }

    #[Test]
    public function it_logs_the_fully_qualified_class_and_method_of_the_caller(): void
    {
        $this->seed(['a']);

        (new CallerFixtureRepository($this->database))->findNames();

        $this->assertSame(CallerFixtureRepository::class . '::findNames', $this->log->entries()[0]->caller);
    }

    #[Test]
    public function it_returns_null_columns_inside_a_single_row(): void
    {
        $this->database->execute('INSERT INTO items (name, flag) VALUES (?, ?)', [null, null]);

        $this->assertSame(['name' => null, 'flag' => null], $this->database->fetchOne('SELECT name, flag FROM items'));
        $this->assertSame(1, $this->log->entries()[1]->rowCount);
    }

    #[Test]
    public function it_returns_null_from_fetch_column_for_a_null_value(): void
    {
        $this->seed(['a']);
        $this->database->execute('UPDATE items SET name = NULL');

        $this->assertNull($this->database->fetchColumn('SELECT name FROM items'));
    }

    #[Test]
    public function it_binds_a_float_param(): void
    {
        $this->assertEquals(1.5, $this->database->fetchColumn('SELECT ? + 0', [1.5]));
    }

    #[Test]
    public function it_returns_zero_for_an_update_that_matches_nothing(): void
    {
        $this->seed(['a']);

        $this->assertSame(0, $this->database->execute('UPDATE items SET flag = 1 WHERE id = ?', [99]));
        $this->assertSame(0, $this->log->entries()[0]->rowCount);
    }

    /**
     * @param list<string> $names
     */
    private function seed(array $names): void
    {
        $statement = $this->pdo()->prepare('INSERT INTO items (name) VALUES (?)');
        foreach ($names as $name) {
            $statement->execute([$name]);
        }
    }
}

final class CallerFixtureRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findNames(): array
    {
        return $this->database->fetchAll('SELECT name FROM items');
    }
}
