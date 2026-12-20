<?php

declare(strict_types=1);

namespace Tests\Ship\Console\Fixture;

use App\Ship\Console\Command;
use App\Ship\Console\CommandResult;
use App\Ship\Console\Input;
use TypeError;

final class TypeErrorCommand implements Command
{
    public function run(Input $input): CommandResult
    {
        throw new TypeError('type boom');
    }
}
