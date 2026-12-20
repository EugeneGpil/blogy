<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Database\NullQueryLog;
use App\Ship\Database\QueryLogEntry;
use App\Ship\Database\RecordingQueryLog;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QueryLogTest extends TestCase
{
    #[Test]
    public function it_records_entries_in_order(): void
    {
        $log = new RecordingQueryLog();
        $first = new QueryLogEntry('SELECT 1', [], 0.5, 1, 'A::a');
        $second = new QueryLogEntry('SELECT ?', [2], 1.5, 1, 'B::b');

        $log->record($first);
        $log->record($second);

        $this->assertSame([$first, $second], $log->entries());
    }

    #[Test]
    public function it_starts_empty(): void
    {
        $this->assertSame([], (new RecordingQueryLog())->entries());
    }

    #[Test]
    public function it_keeps_a_duplicate_entry(): void
    {
        $log = new RecordingQueryLog();
        $entry = new QueryLogEntry('SELECT 1', [], 0.5, 1, 'A::a');

        $log->record($entry);
        $log->record($entry);

        $this->assertCount(2, $log->entries());
    }

    #[Test]
    public function it_drops_everything_in_the_null_log(): void
    {
        $log = new NullQueryLog();

        $log->record(new QueryLogEntry('SELECT 1', [], 0.5, 1, 'A::a'));

        $this->assertSame([], $log->entries());
    }

    #[Test]
    public function it_exposes_the_entry_fields(): void
    {
        $entry = new QueryLogEntry('SELECT ?', ['x', 1, null, true, 1.5], 2.5, 3, 'A::a');

        $this->assertSame('SELECT ?', $entry->sql);
        $this->assertSame(['x', 1, null, true, 1.5], $entry->params);
        $this->assertSame(2.5, $entry->milliseconds);
        $this->assertSame(3, $entry->rowCount);
        $this->assertSame('A::a', $entry->caller);
    }
}
