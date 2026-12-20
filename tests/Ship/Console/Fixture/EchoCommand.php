<?php

declare(strict_types=1);

namespace Tests\Ship\Console\Fixture;

use App\Ship\Console\Command;
use App\Ship\Console\CommandResult;
use App\Ship\Console\Input;

final class EchoCommand implements Command
{
    public function run(Input $input): CommandResult
    {
        return CommandResult::output([$input->commandName, ...$input->arguments]);
    }
}
