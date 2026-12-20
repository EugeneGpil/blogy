<?php

declare(strict_types=1);

use App\Command\GenerateSitemapCommand;
use App\Command\SeedCommand;
use App\Command\SyncCategoryViewsCommand;
use App\Ship\Console\ScheduleRunCommand;
use App\Ship\Database\MigrateCommand;
use App\Ship\Database\MigrateFreshCommand;
use App\Ship\Database\MigrateRollbackCommand;

return [
    MigrateCommand::class => 'apply the pending migrations',
    MigrateFreshCommand::class => 'drop every table and migrate from scratch',
    MigrateRollbackCommand::class => 'undo the last batch of migrations',
    SeedCommand::class => 'fill the blog with generated categories, articles and images',
    GenerateSitemapCommand::class => 'write the sitemap files and robots.txt to public/',
    SyncCategoryViewsCommand::class => 'sync category views now',
    ScheduleRunCommand::class => 'run the scheduled commands that are due',
];
