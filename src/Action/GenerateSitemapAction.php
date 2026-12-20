<?php

declare(strict_types=1);

namespace App\Action;

use App\Models\SitemapReport;
use App\Seo\SitemapFileName;
use App\Seo\SitemapFiles;
use App\Seo\SitemapUrlBuilder;
use App\Task\WriteArticleSitemapsTask;
use App\Task\WriteCategorySitemapsTask;

final class GenerateSitemapAction
{
    public function __construct(
        private readonly WriteCategorySitemapsTask $categoriesTask,
        private readonly WriteArticleSitemapsTask $articlesTask,
        private readonly SitemapFiles $files,
        private readonly SitemapUrlBuilder $urlBuilder,
        private readonly SitemapFileName $sitemapFileName,
    ) {
    }

    public function run(): SitemapReport
    {
        // Built first: an unset APP_URL throws here, before any file is touched.
        $indexUrl = $this->urlBuilder->buildIndexUrl();

        $categories = $this->categoriesTask->run();
        $articles = $this->articlesTask->run();
        $childFileNames = [...$categories->fileNames, ...$articles->fileNames];

        $this->files->writeIndex(
            $this->sitemapFileName->index(),
            array_map($this->urlBuilder->buildFileUrl(...), $childFileNames),
        );
        $staleFileCount = $this->files->removeStale($childFileNames);
        $this->files->writeRobots($indexUrl);

        return new SitemapReport(
            count($childFileNames),
            $categories->urlCount + $articles->urlCount,
            $staleFileCount,
        );
    }
}
