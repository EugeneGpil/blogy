<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Database\Database;
use App\Ship\Database\PreparedQuery;
use App\Ship\Database\RecordingQueryLog;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class DatabaseTransactionTest extends DatabaseTestCase
{
    private RecordingQueryLog $log;
    private Database $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo()->exec('CREATE TABLE items (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NULL, flag INT NULL)');
        $this->log = new RecordingQueryLog();
        $this->database = new Database($this->pdo(), $this->log);
    }

    #[Test]
    public function it_commits_and_returns_the_closure_result(): void
    {
        $result = $this->database->transaction(function (): string {
            $this->database->execute('INSERT INTO items (name) VALUES (?)', ['a']);

            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertSame(1, (int)$this->fetchValue('SELECT COUNT(*) FROM items', [], $this->newConnection()));
    }

    #[Test]
    public function it_rolls_back_and_rethrows_the_same_exception(): void
    {
        $thrown = new RuntimeException('boom');

        try {
            $this->database->transaction(function () use ($thrown): void {
                $this->database->execute('INSERT INTO items (name) VALUES (?)', ['a']);
                throw $thrown;
            });
        } catch (RuntimeException $caught) {
            $this->assertSame($thrown, $caught);
        }

        $this->assertSame(0, (int)$this->fetchValue('SELECT COUNT(*) FROM items'));
    }

    #[Test]
    public function it_refuses_a_nested_transaction(): void
    {
        $this->expectException(LogicException::class);

        $this->database->transaction(function (): void {
            $this->database->transaction(static fn(): null => null);
        });
    }

    #[Test]
    public function it_allows_a_new_transaction_after_a_failed_one(): void
    {
        try {
            $this->database->transaction(static function (): void {
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame('ok', $this->database->transaction(static fn(): string => 'ok'));
    }

    #[Test]
    public function it_returns_the_affected_rows_of_a_prepared_execute(): void
    {
        $this->database->execute('INSERT INTO items (name) VALUES (?)', ['a']);
        $this->database->execute('INSERT INTO items (name) VALUES (?)', ['b']);
        $query = $this->database->prepare('UPDATE items SET flag = ? WHERE id >= ?');

        $this->assertInstanceOf(PreparedQuery::class, $query);
        $this->assertSame(2, $query->execute([7, 1]));
    }

    #[Test]
    public function it_logs_each_execute_of_a_reused_prepared_query(): void
    {
        $query = $this->database->prepare('INSERT INTO items (name) VALUES (?)');

        $query->execute(['a']);
        $query->execute(['b']);
        $query->execute(['c']);

        $entries = $this->log->entries();
        $this->assertCount(3, $entries);
        $this->assertSame(['INSERT INTO items (name) VALUES (?)'], array_values(array_unique(array_map(static fn($entry): string => $entry->sql, $entries))));
        $this->assertSame([['a'], ['b'], ['c']], array_map(static fn($entry): array => $entry->params, $entries));
        $this->assertSame([1, 1, 1], array_map(static fn($entry): int => $entry->rowCount, $entries));
        $this->assertSame(3, (int)$this->fetchValue('SELECT COUNT(*) FROM items'));
    }

    #[Test]
    public function it_types_null_and_int_params(): void
    {
        $query = $this->database->prepare('INSERT INTO items (name, flag) VALUES (?, ?)');

        $query->execute([null, 5]);

        $this->assertSame(['name' => null, 'flag' => 5], $this->database->fetchOne('SELECT name, flag FROM items'));
    }

    #[Test]
    public function it_binds_an_int_in_a_limit_of_a_prepared_query(): void
    {
        $this->database->execute('INSERT INTO items (name) VALUES (?), (?), (?)', ['a', 'b', 'c']);
        $query = $this->database->prepare('UPDATE items SET flag = 1 ORDER BY id LIMIT ?');

        $this->assertSame(2, $query->execute([2]));
    }

    #[Test]
    public function it_runs_a_prepared_query_without_params(): void
    {
        $this->database->execute('INSERT INTO items (name) VALUES (?)', ['a']);

        $this->assertSame(1, $this->database->prepare('UPDATE items SET flag = 1')->execute());
    }

    #[Test]
    public function it_returns_the_last_insert_id_as_an_int(): void
    {
        $this->database->execute('INSERT INTO items (name) VALUES (?)', ['a']);
        $this->database->execute('INSERT INTO items (name) VALUES (?)', ['b']);

        $this->assertSame(2, $this->database->lastInsertId());
    }

    #[Test]
    public function it_keeps_logging_run_queries_with_every_field(): void
    {
        $this->database->execute('INSERT INTO items (name) VALUES (?)', ['a']);

        $entry = $this->log->entries()[0];
        $this->assertSame('INSERT INTO items (name) VALUES (?)', $entry->sql);
        $this->assertSame(['a'], $entry->params);
        $this->assertGreaterThanOrEqual(0.0, $entry->milliseconds);
        $this->assertSame(1, $entry->rowCount);
        $this->assertStringEndsWith('DatabaseTransactionTest::it_keeps_logging_run_queries_with_every_field', $entry->caller);
    }
}
