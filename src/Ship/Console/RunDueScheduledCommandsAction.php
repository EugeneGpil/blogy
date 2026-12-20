<?php

declare(strict_types=1);

namespace App\Ship\Console;

use DateTimeImmutable;

final class RunDueScheduledCommandsAction
{
    public function __construct(
        private readonly ScheduledCommandRepository $scheduledCommands,
        private readonly Schedule $schedule,
    ) {
    }

    /**
     * @param DateTimeImmutable $now
     * @return list<string> names of the commands this worker claimed and must run now
     */
    public function run(DateTimeImmutable $now): array
    {
        $dueNames = [];
        foreach ($this->schedule->commands as $scheduled) {
            if (!$this->scheduledCommands->tryClaim($scheduled->commandName, $scheduled->everyMinutes, $now)) {
                continue;
            }

            $dueNames[] = $scheduled->commandName;
        }

        return $dueNames;
    }
}
