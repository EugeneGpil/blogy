<?php

declare(strict_types=1);

namespace App\Task;

use App\Models\SitemapWriteResult;
use App\Repository\ArticleRepository;
use App\Seo\SitemapFileName;
use App\Seo\SitemapFiles;
use App\Seo\SitemapPaging;
use App\Seo\SitemapUrlBuilder;
use Generator;
use InvalidArgumentException;

final class WriteArticleSitemapsTask
{
    public function __construct(
        private readonly ArticleRepository $articleRepository,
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
        $pages = $this->paging->countPagesUpToId($this->articleRepository->findMaxId());

        $fileNames = [];
        $urlCount = 0;
        for ($page = SitemapPaging::FIRST_PAGE; $page <= $pages; $page++) {
            $chunks = $this->streamSlugChunks($this->paging->getAfterId($page), $this->paging->getThroughId($page));
            if (!$chunks->valid()) {
                continue;
            }

            $fileName = $this->sitemapFileName->articles($page);
            $urlCount += $this->files->writeUrlSet($fileName, $this->streamLocations($chunks));
            $fileNames[] = $fileName;
        }

        return new SitemapWriteResult($fileNames, $urlCount);
    }

    /**
     * @param int $afterId
     * @param int $throughId
     * @return Generator<int, list<string>>
     */
    private function streamSlugChunks(int $afterId, int $throughId): Generator
    {
        for ($fromId = $afterId; $fromId < $throughId; $fromId += $this->readChunkSize) {
            $slugs = $this->articleRepository->findSlugsByIdRange($fromId, min($fromId + $this->readChunkSize, $throughId));
            if ($slugs === []) {
                continue;
            }

            yield $slugs;
        }
    }

    /**
     * @param Generator<int, list<string>> $chunks
     * @return Generator<int, string>
     */
    private function streamLocations(Generator $chunks): Generator
    {
        foreach ($chunks as $slugs) {
            foreach ($slugs as $slug) {
                yield $this->urlBuilder->buildArticleUrl($slug);
            }
        }
    }
}
