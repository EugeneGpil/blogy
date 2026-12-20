<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

use App\Ship\Console\Command;
use App\Ship\Console\CommandRunner;
use App\Ship\Console\Input;
use App\Ship\Container;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\ServiceTestCase;
use Tests\Ship\Console\Fixture\EchoCommand;
use Tests\Ship\Console\Fixture\FailingCommand;
use Tests\Ship\Console\Fixture\ThrowingCommand;
use Tests\Ship\Console\Fixture\TypeErrorCommand;

final class CommandRunnerTest extends ServiceTestCase
{
    /** @var list<string> */
    private array $resolved = [];

    protected function setUp(): void
    {
        $this->resolved = [];
    }

    #[Test]
    public function it_returns_the_result_of_a_registered_command_unchanged(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes', '<first> <second>');

        $result = $runner->run(new Input('demo:echo', ['a', 'b']));

        $this->assertSame(['demo:echo', 'a', 'b'], $result->outputLines);
        $this->assertSame([], $result->errorLines);
        $this->assertSame(0, $result->exitCode());
    }

    #[Test]
    public function it_prefixes_the_error_lines_of_a_failing_command_with_its_group(): void
    {
        $runner = $this->runner();
        $runner->register('demo:fail', FailingCommand::class, 'Fails');

        $result = $runner->run(new Input('demo:fail', []));

        $this->assertSame(['demo: bad input'], $result->errorLines);
        $this->assertSame([], $result->outputLines);
        $this->assertSame(1, $result->exitCode());
    }

    #[Test]
    public function it_leaves_the_output_lines_of_a_command_unprefixed(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes', '<word>');

        $result = $runner->run(new Input('demo:echo', ['x']));

        $this->assertSame(['demo:echo', 'x'], $result->outputLines);
    }

    #[Test]
    public function it_refuses_an_argument_for_a_command_without_placeholders_and_never_resolves_it(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');

        $result = $runner->run(new Input('demo:echo', ['x']));

        $this->assertSame(['demo: usage: php bin/console.php demo:echo'], $result->errorLines);
        $this->assertSame([], $result->outputLines);
        $this->assertSame(1, $result->exitCode());
        $this->assertSame([], $this->resolved, 'the command must not be built on a usage error');
    }

    #[Test]
    public function it_refuses_a_missing_argument_with_the_placeholder_in_the_usage_line(): void
    {
        $runner = $this->runner();
        $runner->register('demo:job', EchoCommand::class, 'Runs a job', '<job name>');

        $result = $runner->run(new Input('demo:job', []));

        $this->assertSame(['demo: usage: php bin/console.php demo:job <job name>'], $result->errorLines);
        $this->assertSame([], $this->resolved);
    }

    #[Test]
    public function it_refuses_too_many_arguments_for_a_command_with_one_placeholder(): void
    {
        $runner = $this->runner();
        $runner->register('demo:job', EchoCommand::class, 'Runs a job', '<job name>');

        $result = $runner->run(new Input('demo:job', ['a', 'b']));

        $this->assertSame(['demo: usage: php bin/console.php demo:job <job name>'], $result->errorLines);
        $this->assertSame(1, $result->exitCode());
        $this->assertSame([], $this->resolved);
    }

    #[Test]
    public function it_runs_a_command_whose_argument_count_matches_its_placeholder(): void
    {
        $runner = $this->runner();
        $runner->register('demo:job', EchoCommand::class, 'Runs a job', '<job name>');

        $result = $runner->run(new Input('demo:job', ['sync']));

        $this->assertSame(['demo:job', 'sync'], $result->outputLines);
        $this->assertSame([EchoCommand::class], $this->resolved);
    }

    #[Test]
    public function it_counts_space_separated_placeholders_as_that_many_arguments(): void
    {
        $runner = $this->runner();
        $runner->register('demo:two', EchoCommand::class, 'Takes two', '<from> <to>');

        $tooFew = $runner->run(new Input('demo:two', ['a']));
        $tooMany = $runner->run(new Input('demo:two', ['a', 'b', 'c']));
        $exact = $runner->run(new Input('demo:two', ['a', 'b']));

        $this->assertSame(['demo: usage: php bin/console.php demo:two <from> <to>'], $tooFew->errorLines);
        $this->assertSame(['demo: usage: php bin/console.php demo:two <from> <to>'], $tooMany->errorLines);
        $this->assertSame(0, $exact->exitCode());
    }

    #[Test]
    public function it_treats_an_empty_string_argument_as_an_argument(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');

        $result = $runner->run(new Input('demo:echo', ['']));

        $this->assertSame(1, $result->exitCode());
        $this->assertSame([], $this->resolved);
    }

    #[Test]
    public function it_checks_the_arguments_of_an_unknown_command_as_unknown_first(): void
    {
        $result = $this->runner()->run(new Input('demo:nope', ['x']));

        $this->assertSame('console: unknown command demo:nope', $result->errorLines[0]);
    }

    #[Test]
    public function it_leaves_the_list_format_unchanged_when_a_command_has_placeholders(): void
    {
        $runner = $this->runner();
        $runner->register('demo:job', EchoCommand::class, 'Runs a job', '<job name>');

        $result = $runner->run(new Input('list', []));

        $this->assertSame(['available commands:', '  demo:job  Runs a job'], $result->outputLines);
    }

    #[Test]
    public function it_resolves_only_the_command_that_is_called(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');
        $runner->register('demo:fail', FailingCommand::class, 'Fails');

        $runner->run(new Input('demo:echo', []));

        $this->assertSame([EchoCommand::class], $this->resolved);
    }

    #[Test]
    public function it_resolves_nothing_when_registering(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');

        $this->assertSame([], $this->resolved);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function listNames(): array
    {
        return [
            'empty name' => [''],
            'list' => ['list'],
            'help' => ['help'],
            'double dash help' => ['--help'],
        ];
    }

    #[Test]
    #[DataProvider('listNames')]
    public function it_lists_the_commands_sorted_by_name_with_exit_zero(string $name): void
    {
        $runner = $this->runner();
        $runner->register('b:run', EchoCommand::class, 'Second one');
        $runner->register('a:run', FailingCommand::class, 'First one');

        $result = $runner->run(new Input($name, []));

        $this->assertSame(
            ['available commands:', '  a:run  First one', '  b:run  Second one'],
            $result->outputLines,
        );
        $this->assertSame([], $result->errorLines);
        $this->assertSame(0, $result->exitCode());
    }

    #[Test]
    public function it_pads_names_to_the_longest_name_so_the_descriptions_line_up(): void
    {
        $runner = $this->runner();
        $runner->register('long:name', EchoCommand::class, 'Second one');
        $runner->register('a', FailingCommand::class, 'First one');

        $result = $runner->run(new Input('list', []));

        $this->assertSame(
            [
                'available commands:',
                '  a          First one',
                '  long:name  Second one',
            ],
            $result->outputLines,
        );
    }

    #[Test]
    public function it_keeps_a_two_space_gap_when_all_names_have_the_same_length(): void
    {
        $runner = $this->runner();
        $runner->register('bb', EchoCommand::class, 'Second one');
        $runner->register('aa', FailingCommand::class, 'First one');

        $result = $runner->run(new Input('list', []));

        $this->assertSame(['available commands:', '  aa  First one', '  bb  Second one'], $result->outputLines);
    }

    #[Test]
    public function it_sizes_the_padding_by_the_longest_name_even_when_it_sorts_first(): void
    {
        $runner = $this->runner();
        $runner->register('a:long-name', EchoCommand::class, 'First one');
        $runner->register('b', FailingCommand::class, 'Second one');

        $result = $runner->run(new Input('list', []));

        $this->assertSame(
            ['available commands:', '  a:long-name  First one', '  ' . str_pad('b', 11) . '  Second one'],
            $result->outputLines,
        );
    }

    #[Test]
    public function it_resolves_no_command_when_listing(): void
    {
        $runner = $this->runner();
        $runner->register('b:run', EchoCommand::class, 'Second one');

        $runner->run(new Input('list', []));

        $this->assertSame([], $this->resolved);
    }

    #[Test]
    public function it_lists_an_empty_registry_with_only_the_heading(): void
    {
        $result = $this->runner()->run(new Input('list', []));

        $this->assertSame(['available commands:'], $result->outputLines);
        $this->assertSame(0, $result->exitCode());
    }

    #[Test]
    public function it_reports_an_unknown_command_on_the_error_lines_with_exit_one(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');

        $result = $runner->run(new Input('demo:nope', []));

        $this->assertSame(
            ['console: unknown command demo:nope', 'run "list" to see the commands'],
            $result->errorLines,
        );
        $this->assertSame([], $result->outputLines);
        $this->assertSame(1, $result->exitCode());
        $this->assertSame([], $this->resolved);
    }

    #[Test]
    public function it_treats_command_names_as_case_sensitive(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');

        $result = $runner->run(new Input('Demo:Echo', []));

        $this->assertSame(1, $result->exitCode());
    }

    #[Test]
    public function it_turns_an_exception_into_an_error_line_prefixed_with_the_command_group(): void
    {
        $runner = $this->runner();
        $runner->register('migrate:boom', ThrowingCommand::class, 'Throws');

        $result = $runner->run(new Input('migrate:boom', []));

        $this->assertSame(['migrate: boom'], $result->errorLines);
        $this->assertSame([], $result->outputLines);
        $this->assertSame(1, $result->exitCode());
    }

    #[Test]
    public function it_takes_the_group_from_the_part_before_the_first_colon(): void
    {
        $runner = $this->runner();
        $runner->register('demo:run', ThrowingCommand::class, 'Throws', '<word>');

        $result = $runner->run(new Input('demo:run', ['x']));

        $this->assertSame(['demo: boom'], $result->errorLines);
    }

    #[Test]
    public function it_catches_an_error_as_well_as_an_exception(): void
    {
        $runner = $this->runner();
        $runner->register('demo:error', TypeErrorCommand::class, 'Errors');

        $result = $runner->run(new Input('demo:error', []));

        $this->assertSame(['demo: type boom'], $result->errorLines);
        $this->assertSame(1, $result->exitCode());
    }

    #[Test]
    public function it_turns_an_exception_of_the_resolver_into_an_error_line(): void
    {
        $runner = $this->runnerResolvedBy(static function (string $class): Command {
            throw new RuntimeException("cannot build $class");
        });
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');

        $result = $runner->run(new Input('demo:echo', []));

        $this->assertSame(['demo: cannot build ' . EchoCommand::class], $result->errorLines);
        $this->assertSame(1, $result->exitCode());
    }

    #[Test]
    public function it_refuses_to_register_a_name_twice(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');

        $this->expectException(LogicException::class);

        $runner->register('demo:echo', FailingCommand::class, 'Again');
    }

    #[Test]
    public function it_keeps_the_first_command_after_a_refused_duplicate(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes');
        try {
            $runner->register('demo:echo', FailingCommand::class, 'Again');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $result = $runner->run(new Input('demo:echo', []));

        $this->assertSame(0, $result->exitCode());
    }

    private function runner(): CommandRunner
    {
        $container = $this->bindInNewContainer(CommandRunner::class, fn(Container $container): CommandRunner => new CommandRunner(function (string $class) use ($container): Command {
            $this->resolved[] = $class;

            return $container->get($class);
        }));

        return $container->get(CommandRunner::class);
    }

    private function runnerResolvedBy(Closure $resolver): CommandRunner
    {
        $container = $this->bindInNewContainer(CommandRunner::class, static fn(): CommandRunner => new CommandRunner($resolver));

        return $container->get(CommandRunner::class);
    }
}
