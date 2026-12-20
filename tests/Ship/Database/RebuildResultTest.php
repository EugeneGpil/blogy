<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Database\RebuildResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class RebuildResultTest extends TestCase
{
    #[Test]
    public function it_holds_the_dropped_tables_and_the_applied_names_as_given(): void
    {
        $result = new RebuildResult(['images', 'articles'], ['0001_a.sql', '0002_b.sql']);

        $this->assertSame(['images', 'articles'], $result->droppedTables);
        $this->assertSame(['0001_a.sql', '0002_b.sql'], $result->appliedNames);
    }

    #[Test]
    public function it_can_hold_empty_lists(): void
    {
        $result = new RebuildResult([], []);

        $this->assertSame([], $result->droppedTables);
        $this->assertSame([], $result->appliedNames);
    }

    #[Test]
    public function it_is_a_readonly_class(): void
    {
        $this->assertTrue((new ReflectionClass(RebuildResult::class))->isReadOnly());
    }

    #[Test]
    public function it_is_immutable_after_construction(): void
    {
        $result = new RebuildResult(['a'], ['b']);

        $this->expectException(\Error::class);

        (new \ReflectionProperty(RebuildResult::class, 'droppedTables'))->setValue($result, []);
    }
}
