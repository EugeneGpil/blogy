<?php

declare(strict_types=1);

namespace App\Ship\Database;

use App\Ship\Console\Command;
use App\Ship\Console\CommandResult;
use App\Ship\Console\Input;

final class MigrateFreshCommand implements Command
{
    public const NAME = 'migrate:fresh';

    public function __construct(
        private readonly RebuildSchemaAction $rebuildSchema,
        private readonly MigrationLines $migrationLines,
    ) {
    }

    public function run(Input $input): CommandResult
    {
        $rebuildResult = $this->rebuildSchema->run();

        return CommandResult::output([
            ...$this->migrationLines->describeDropped($rebuildResult->droppedTables),
            ...$this->migrationLines->describeApplied($rebuildResult->appliedNames),
        ]);
    }
}
