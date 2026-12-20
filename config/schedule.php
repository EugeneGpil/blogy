<?php

declare(strict_types=1);

use App\Command\SyncCategoryViewsCommand;

// command class => run every N minutes
return [
    SyncCategoryViewsCommand::class => 10,
];
