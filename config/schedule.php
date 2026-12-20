<?php

declare(strict_types=1);

use App\Command\GenerateSitemapCommand;
use App\Command\SyncCategoryViewsCommand;

// command class => run every N minutes; the scheduler ticks every 10 minutes, so use multiples of 10
return [
    SyncCategoryViewsCommand::class => 10,
    GenerateSitemapCommand::class => 24 * 60,
];
