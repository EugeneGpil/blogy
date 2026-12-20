<?php

declare(strict_types=1);

namespace App\Task;

use App\Models\SitemapWriteResult;
use App\Repository\CategoryRepository;
use App\Seo\SitemapFileName;
use App\Seo\SitemapFiles;
use App\Seo\SitemapPaging;
use App\Seo\SitemapUrlBuilder;
use Generator;
use InvalidArgumentException;

final class WriteCategorySitemapsTask
{
    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly SitemapPaging $paging,
        private readonly SitemapUrlBuilder $urlBuilder,
        private readonly SitemapFileName $sitemapFileName,
        private readonly SitemapFiles $files,
        private readonly int $readChunkSize = SitemapPaging::READ_CHUNK_SIZE,
    ) {
        if ($readChunkSize < 1) {
            throw new InvalidArgumentException("read chunk size must be at least 1, got $readChunkSize");
        }
    }

    public function run(): SitemapWriteResult
    {
        $homeUrlCount = 1;
        $pages = max(
            SitemapPaging::FIRST_PAGE,
            $this->paging->countPages($this->categoryRepository->countAll() + $homeUrlCount),
        );

        $fileNames = [];
        $urlCount = 0;
        for ($page = SitemapPaging::FIRST_PAGE; $page <= $pages; $page++) {
            $fileName = $this->sitemapFileName->categories($page);
            $urlCount += $this->files->writeUrlSet($fileName, $this->streamLocations($page));
            $fileNames[] = $fileName;
        }

        return new SitemapWriteResult($fileNames, $urlCount);
    }

    /**
     * @param int $page
     * @return Generator<int, string>
     */
    private function streamLocations(int $page): Generator
    {
        $remaining = $this->paging->getUrlsPerFile();
        $offset = $this->paging->getOffset($page);
        if ($page === SitemapPaging::FIRST_PAGE) {
            yield $this->urlBuilder->buildHomeUrl();
            $remaining--;
        } else {
            $offset--;
        }

        while ($remaining > 0) {
            $limit = min($this->readChunkSize, $remaining);
            $slugs = $this->categoryRepository->findSlugsPage($limit, $offset);
            foreach ($slugs as $slug) {
                yield $this->urlBuilder->buildCategoryUrl($slug);
            }

            if (count($slugs) < $limit) {
                return;
            }
            $remaining -= $limit;
            $offset += $limit;
        }
    }
}
