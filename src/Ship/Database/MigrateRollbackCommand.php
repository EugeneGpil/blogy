<?php

declare(strict_types=1);

namespace App\Ship\Database;

use App\Ship\Console\Command;
use App\Ship\Console\CommandResult;
use App\Ship\Console\Input;

final class MigrateRollbackCommand implements Command
{
    public const NAME = 'migrate:rollback';

    public function __construct(
        private readonly RollbackSchemaAction $rollbackSchema,
        private readonly MigrationLines $migrationLines,
    ) {
    }

    public function run(Input $input): CommandResult
    {
        $rolledBackNames = $this->rollbackSchema->run();

        return CommandResult::output($this->migrationLines->describeRolledBack($rolledBackNames));
    }
}
