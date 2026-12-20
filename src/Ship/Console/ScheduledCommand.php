<?php

declare(strict_types=1);

namespace App\Ship\Console;

final readonly class ScheduledCommand
{
    public function __construct(
        public string $commandName,
        public int $everyMinutes,
    ) {
    }
}
