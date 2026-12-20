<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

final readonly class ProcessResult
{
    public function __construct(
        public int $exitCode,
        public string $stdout,
        public string $stderr,
    ) {
    }
}
