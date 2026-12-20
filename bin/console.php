<?php

declare(strict_types=1);

use App\Ship\Console\CommandRunner;
use App\Ship\Console\Input;

$container = require __DIR__ . '/bootstrap.php';

$runner = $container->get(CommandRunner::class);

$result = $runner->run(Input::fromArgv($argv));
foreach ($result->outputLines as $line) {
    echo "$line\n";
}

foreach ($result->errorLines as $line) {
    fwrite(STDERR, "$line\n");
}

exit($result->exitCode());
