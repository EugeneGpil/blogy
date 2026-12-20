<?php

declare(strict_types=1);

namespace App\Ship\Console;

final readonly class Schedule
{
    /**
     * @param list<ScheduledCommand> $commands
     */
    public function __construct(public array $commands)
    {
    }
}
