<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

use App\Ship\Console\CommandResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class CommandResultTest extends TestCase
{
    #[Test]
    public function it_holds_output_lines_and_no_error_lines_when_built_with_output(): void
    {
        $result = CommandResult::output(['a', 'b']);

        $this->assertSame(['a', 'b'], $result->outputLines);
        $this->assertSame([], $result->errorLines);
    }

    #[Test]
    public function it_exits_with_zero_when_there_are_no_error_lines(): void
    {
        $this->assertSame(0, CommandResult::output(['a'])->exitCode());
    }

    #[Test]
    public function it_exits_with_zero_for_an_empty_output(): void
    {
        $result = CommandResult::output([]);

        $this->assertSame([], $result->outputLines);
        $this->assertSame(0, $result->exitCode());
    }

    #[Test]
    public function it_holds_one_error_line_and_no_output_when_built_as_a_failure(): void
    {
        $result = CommandResult::failure('went wrong');

        $this->assertSame(['went wrong'], $result->errorLines);
        $this->assertSame([], $result->outputLines);
    }

    #[Test]
    public function it_exits_with_one_for_a_failure(): void
    {
        $this->assertSame(1, CommandResult::failure('x')->exitCode());
    }

    #[Test]
    public function it_exits_with_one_when_output_and_error_lines_are_mixed(): void
    {
        $result = new CommandResult(['fine'], ['bad']);

        $this->assertSame(1, $result->exitCode());
        $this->assertSame(['fine'], $result->outputLines);
    }

    #[Test]
    public function it_exits_with_zero_when_built_empty(): void
    {
        $this->assertSame(0, (new CommandResult([], []))->exitCode());
    }

    #[Test]
    public function it_is_a_readonly_class(): void
    {
        $this->assertTrue((new ReflectionClass(CommandResult::class))->isReadOnly());
    }
}
