<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

use App\Command\SeedCommand;
use App\Ship\Console\Command;
use App\Ship\Console\CommandRunner;
use App\Ship\Console\Input;
use App\Ship\Container;
use App\Ship\Database\MigrateCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;
use Tests\Ship\Console\Fixture\EchoCommand;

final class CommandPlaceholdersTest extends ServiceTestCase
{
    /**
     * @return array<string, array{0: string, 1: int, 2: bool}>
     */
    public static function argumentCounts(): array
    {
        return [
            'optional only, none' => ['[a]', 0, true],
            'optional only, one' => ['[a]', 1, true],
            'optional only, too many' => ['[a]', 2, false],
            'two optional, none' => ['[a] [b]', 0, true],
            'two optional, two' => ['[a] [b]', 2, true],
            'two optional, three' => ['[a] [b]', 3, false],
            'mixed, none' => ['<a> [b]', 0, false],
            'mixed, required only' => ['<a> [b]', 1, true],
            'mixed, both' => ['<a> [b]', 2, true],
            'mixed, too many' => ['<a> [b]', 3, false],
            'required only, none' => ['<a>', 0, false],
            'required only, exact' => ['<a>', 1, true],
            'no placeholders, none' => ['', 0, true],
            'no placeholders, one' => ['', 1, false],
        ];
    }

    #[Test]
    #[DataProvider('argumentCounts')]
    public function it_accepts_only_the_argument_counts_the_placeholders_allow(string $placeholders, int $count, bool $isAccepted): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes', $placeholders);
        $arguments = array_slice(['x', 'y', 'z'], 0, $count);

        $result = $runner->run(new Input('demo:echo', $arguments));

        if ($isAccepted) {
            $this->assertSame([], $result->errorLines);
            $this->assertSame(['demo:echo', ...$arguments], $result->outputLines);

            return;
        }
        $this->assertSame(1, $result->exitCode());
        $this->assertSame([], $result->outputLines);
        $this->assertStringStartsWith('demo: usage: php bin/console.php demo:echo', $result->errorLines[0]);
    }

    #[Test]
    public function it_shows_the_optional_placeholder_in_the_usage_line(): void
    {
        $runner = $this->runner();
        $runner->register('demo:echo', EchoCommand::class, 'Echoes', '<a> [b]');

        $result = $runner->run(new Input('demo:echo', []));

        $this->assertSame(['demo: usage: php bin/console.php demo:echo <a> [b]'], $result->errorLines);
    }

    #[Test]
    public function it_gives_a_command_without_an_override_an_empty_arguments_constant(): void
    {
        $this->assertSame('', Command::ARGUMENTS);
        $this->assertSame('', MigrateCommand::ARGUMENTS);
    }

    #[Test]
    public function it_declares_optional_arguments_on_the_seed_command(): void
    {
        $this->assertNotSame('', SeedCommand::ARGUMENTS);
    }

    #[Test]
    public function it_registers_a_real_command_without_arguments_as_taking_none(): void
    {
        $runner = $this->newContainer()->get(CommandRunner::class);

        $result = $runner->run(new Input('migrate', ['extra']));

        $this->assertSame(1, $result->exitCode());
        $this->assertStringContainsString('usage', $result->errorLines[0]);
    }

    private function runner(): CommandRunner
    {
        $container = $this->bindInNewContainer(
            CommandRunner::class,
            static fn(Container $container): CommandRunner => new CommandRunner($container->get(...)),
        );

        return $container->get(CommandRunner::class);
    }
}
