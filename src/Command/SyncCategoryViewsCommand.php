<?php

declare(strict_types=1);

namespace App\Command;

use App\Action\SyncCategoryViewsAction;
use App\Ship\Console\Command;
use App\Ship\Console\CommandResult;
use App\Ship\Console\Input;

final class SyncCategoryViewsCommand implements Command
{
    public const NAME = 'category-views:sync';

    public function __construct(private readonly SyncCategoryViewsAction $syncCategoryViewsAction)
    {
    }

    public function run(Input $input): CommandResult
    {
        $rowsChanged = $this->syncCategoryViewsAction->run();

        return CommandResult::output(["category-views: $rowsChanged rows synced"]);
    }
}
