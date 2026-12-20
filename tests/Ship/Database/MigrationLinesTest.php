<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Database\MigrationLines;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class MigrationLinesTest extends ServiceTestCase
{
    #[Test]
    public function it_says_nothing_to_migrate_for_an_empty_list(): void
    {
        $this->assertSame(['nothing to migrate'], $this->getService(MigrationLines::class)->describeApplied([]));
    }

    #[Test]
    public function it_prints_one_migrated_line_per_name_in_the_given_order(): void
    {
        $lines = $this->getService(MigrationLines::class)->describeApplied(['0001_a.sql', '0002_b.sql']);

        $this->assertSame(['migrated 0001_a.sql', 'migrated 0002_b.sql'], $lines);
    }

    #[Test]
    public function it_says_nothing_to_roll_back_for_an_empty_list(): void
    {
        $this->assertSame(['nothing to roll back'], $this->getService(MigrationLines::class)->describeRolledBack([]));
    }

    #[Test]
    public function it_prints_one_rolled_back_line_per_name_in_the_given_order(): void
    {
        $lines = $this->getService(MigrationLines::class)->describeRolledBack(['0003_c.sql', '0002_b.sql']);

        $this->assertSame(['rolled back 0003_c.sql', 'rolled back 0002_b.sql'], $lines);
    }

    #[Test]
    public function it_returns_lists_with_sequential_keys(): void
    {
        $lines = $this->getService(MigrationLines::class)->describeApplied(['x.sql', 'y.sql']);

        $this->assertSame([0, 1], array_keys($lines));
    }

    #[Test]
    public function it_prints_one_dropped_line_per_table_in_the_given_order(): void
    {
        $lines = $this->getService(MigrationLines::class)->describeDropped(['images', 'articles']);

        $this->assertSame(['dropped images', 'dropped articles'], $lines);
    }

    #[Test]
    public function it_prints_no_dropped_lines_for_no_tables(): void
    {
        $this->assertSame([], $this->getService(MigrationLines::class)->describeDropped([]));
    }
}
