<?php

declare(strict_types=1);

namespace App\Ship\Console;

interface Command
{
    public const ARGUMENTS = '';

    public function run(Input $input): CommandResult;
}
