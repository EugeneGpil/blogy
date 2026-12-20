<?php

declare(strict_types=1);

namespace App\Ship\Database;

use App\Ship\Console\Command;
use App\Ship\Console\CommandResult;
use App\Ship\Console\Input;

final class MigrateCommand implements Command
{
    public const NAME = 'migrate';

    public function __construct(
        private readonly MigrateSchemaAction $migrateSchema,
        private readonly MigrationLines $migrationLines,
    ) {
    }

    public function run(Input $input): CommandResult
    {
        $appliedNames = $this->migrateSchema->run();

        return CommandResult::output($this->migrationLines->describeApplied($appliedNames));
    }
}
