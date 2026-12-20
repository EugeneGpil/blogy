<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

use App\Ship\Console\Input;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class InputTest extends TestCase
{
    #[Test]
    public function it_takes_the_command_name_and_the_arguments_after_the_script_name(): void
    {
        $input = Input::fromArgv(['bin/console.php', 'demo:run', 'sync-category-views', 'extra']);

        $this->assertSame('demo:run', $input->commandName);
        $this->assertSame(['sync-category-views', 'extra'], $input->arguments);
    }

    #[Test]
    public function it_has_no_arguments_when_only_a_command_is_given(): void
    {
        $input = Input::fromArgv(['bin/console.php', 'migrate']);

        $this->assertSame('migrate', $input->commandName);
        $this->assertSame([], $input->arguments);
    }

    #[Test]
    public function it_has_an_empty_command_name_when_only_the_script_name_is_given(): void
    {
        $input = Input::fromArgv(['bin/console.php']);

        $this->assertSame('', $input->commandName);
        $this->assertSame([], $input->arguments);
    }

    #[Test]
    public function it_has_an_empty_command_name_for_an_empty_argv(): void
    {
        $input = Input::fromArgv([]);

        $this->assertSame('', $input->commandName);
        $this->assertSame([], $input->arguments);
    }

    #[Test]
    public function it_keeps_an_empty_argument_as_an_argument(): void
    {
        $input = Input::fromArgv(['bin/console.php', 'demo:run', '']);

        $this->assertSame([''], $input->arguments);
    }

    #[Test]
    public function it_returns_the_arguments_as_a_list_with_sequential_keys(): void
    {
        $input = Input::fromArgv(['bin/console.php', 'x', 'a', 'b', 'c']);

        $this->assertSame([0, 1, 2], array_keys($input->arguments));
    }

    #[Test]
    public function it_reads_flags_as_plain_arguments(): void
    {
        $input = Input::fromArgv(['bin/console.php', 'migrate', '--fresh']);

        $this->assertSame('migrate', $input->commandName);
        $this->assertSame(['--fresh'], $input->arguments);
    }

    #[Test]
    public function it_can_be_built_directly(): void
    {
        $input = new Input('migrate', ['a']);

        $this->assertSame('migrate', $input->commandName);
        $this->assertSame(['a'], $input->arguments);
    }

    #[Test]
    public function it_is_a_readonly_class(): void
    {
        $this->assertTrue((new ReflectionClass(Input::class))->isReadOnly());
    }
}
