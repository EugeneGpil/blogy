<?php

declare(strict_types=1);

namespace App\Ship\Console;

final readonly class CommandSpec
{
    /**
     * @param class-string<Command> $commandClass
     */
    public function __construct(
        public string $name,
        public string $commandClass,
        public string $description,
        public string $usage,
        public int $minArgumentCount,
        public int $maxArgumentCount,
    ) {
    }
}
