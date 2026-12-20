<?php

declare(strict_types=1);

namespace App\Ship\Console;

final readonly class CommandResult
{
    /**
     * @param list<string> $outputLines
     * @param list<string> $errorLines
     */
    public function __construct(
        public array $outputLines,
        public array $errorLines,
    ) {
    }

    /**
     * @param list<string> $outputLines
     */
    public static function output(array $outputLines): self
    {
        return new self($outputLines, []);
    }

    public static function failure(string $message): self
    {
        return new self([], [$message]);
    }

    public function exitCode(): int
    {
        return $this->errorLines === [] ? 0 : 1;
    }
}
