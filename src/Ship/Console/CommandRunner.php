<?php

declare(strict_types=1);

namespace App\Ship\Console;

use Closure;
use LogicException;
use Throwable;

final class CommandRunner
{
    private const LIST_NAMES = ['', 'list', 'help', '--help'];

    /** @var array<string, CommandSpec> */
    private array $specs = [];

    /**
     * @param Closure(class-string<Command>): Command $resolveCommand
     */
    public function __construct(private readonly Closure $resolveCommand)
    {
    }

    /**
     * @param string $name
     * @param class-string<Command> $commandClass
     * @param string $description
     * @param string $argumentPlaceholders
     */
    public function register(
        string $name,
        string $commandClass,
        string $description,
        string $argumentPlaceholders = '',
    ): void {
        if (isset($this->specs[$name])) {
            throw new LogicException("command $name is already registered");
        }

        // Matches one required placeholder: "<job name> <limit>" -> 2 matches.
        $minArgumentCount = (int)preg_match_all('/<[^>]+>/', $argumentPlaceholders);
        // Matches one optional placeholder: "[--fresh] [--seed=N]" -> 2 matches.
        $optionalArgumentCount = (int)preg_match_all('/\[[^\]]+\]/', $argumentPlaceholders);
        $usage = trim("usage: php bin/console.php $name $argumentPlaceholders");
        $this->specs[$name] = new CommandSpec(
            name: $name,
            commandClass: $commandClass,
            description: $description,
            usage: $usage,
            minArgumentCount: $minArgumentCount,
            maxArgumentCount: $minArgumentCount + $optionalArgumentCount,
        );
    }

    public function run(Input $input): CommandResult
    {
        if (in_array($input->commandName, self::LIST_NAMES, true)) {
            return $this->describeCommands();
        }

        $spec = $this->specs[$input->commandName] ?? null;
        if ($spec === null) {
            return new CommandResult([], [
                'console: unknown command ' . $input->commandName,
                'run "list" to see the commands',
            ]);
        }

        $group = $this->extractGroup($spec->name);
        $argumentCount = count($input->arguments);
        if ($argumentCount < $spec->minArgumentCount || $argumentCount > $spec->maxArgumentCount) {
            return $this->prefixErrors(CommandResult::failure($spec->usage), $group);
        }

        try {
            $result = ($this->resolveCommand)($spec->commandClass)->run($input);
        } catch (Throwable $exception) {
            return CommandResult::failure("$group: " . $exception->getMessage());
        }

        return $this->prefixErrors($result, $group);
    }

    private function extractGroup(string $commandName): string
    {
        return explode(':', $commandName)[0];
    }

    private function prefixErrors(CommandResult $result, string $group): CommandResult
    {
        $errorLines = array_map(static fn(string $line): string => "$group: $line", $result->errorLines);

        return new CommandResult($result->outputLines, $errorLines);
    }

    private function describeCommands(): CommandResult
    {
        $specs = $this->specs;
        ksort($specs);

        $nameWidth = max(array_map(static fn(CommandSpec $spec): int => strlen($spec->name), $specs) ?: [0]);

        $lines = ['available commands:'];
        foreach ($specs as $spec) {
            $lines[] = '  ' . str_pad($spec->name, $nameWidth) . "  $spec->description";
        }

        return CommandResult::output($lines);
    }
}
