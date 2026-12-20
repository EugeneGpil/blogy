<?php

declare(strict_types=1);

namespace App\Ship\Console;

use DateTimeImmutable;

final class ScheduleRunCommand implements Command
{
    public const NAME = 'schedule:run';

    public function __construct(
        private readonly RunDueScheduledCommandsAction $runDueScheduledCommands,
        private readonly CommandRunner $commandRunner,
    ) {
    }

    public function run(Input $input): CommandResult
    {
        $outputLines = [];
        $errorLines = [];
        foreach ($this->runDueScheduledCommands->run(new DateTimeImmutable()) as $commandName) {
            $result = $this->commandRunner->run(new Input($commandName, []));
            $outputLines = [...$outputLines, ...$result->outputLines];
            $errorLines = [...$errorLines, ...$result->errorLines];
        }

        return new CommandResult($outputLines, $errorLines);
    }
}
