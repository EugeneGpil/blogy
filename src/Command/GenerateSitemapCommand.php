<?php

declare(strict_types=1);

namespace App\Command;

use App\Action\GenerateSitemapAction;
use App\Ship\Console\Command;
use App\Ship\Console\CommandResult;
use App\Ship\Console\Input;

final class GenerateSitemapCommand implements Command
{
    public const NAME = 'sitemap:generate';

    public function __construct(private readonly GenerateSitemapAction $generateSitemapAction)
    {
    }

    public function run(Input $input): CommandResult
    {
        $report = $this->generateSitemapAction->run();

        return CommandResult::output([
            "sitemap: $report->urlCount urls in $report->childFileCount files, $report->staleFileCount stale files removed",
        ]);
    }
}
