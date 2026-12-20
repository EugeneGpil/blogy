<?php

declare(strict_types=1);

namespace App\Ship\Console;

final readonly class Input
{
    /**
     * @param string $commandName
     * @param list<string> $arguments
     */
    public function __construct(
        public string $commandName,
        public array $arguments,
    ) {
    }

    /**
     * @param list<string> $argv
     */
    public static function fromArgv(array $argv): self
    {
        return new self($argv[1] ?? '', array_slice($argv, 2));
    }
}
