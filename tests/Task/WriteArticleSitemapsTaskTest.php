<?php

declare(strict_types=1);

namespace Tests\Task;

use App\Task\WriteArticleSitemapsTask;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Seo\SitemapTestCase;

final class WriteArticleSitemapsTaskTest extends SitemapTestCase
{
    #[Test]
    public function it_writes_nothing_when_there_are_no_articles(): void
    {
        $result = $this->task()->run();

        $this->assertSame([], $result->fileNames);
        $this->assertSame(0, $result->urlCount);
        $this->assertSame([], $this->listPublicFiles());
    }

    #[Test]
    public function it_lists_article_urls_in_id_order(): void
    {
        $this->insertArticleWithId(2);
        $this->insertArticleWithId(1);

        $result = $this->task()->run();

        $this->assertSame(['sitemap-articles-1.xml'], $result->fileNames);
        $this->assertSame(2, $result->urlCount);
        $this->assertSame(
            [self::BASE . '/article/article-1', self::BASE . '/article/article-2'],
            $this->readLocations('sitemap-articles-1.xml'),
        );
    }

    #[Test]
    public function it_splits_articles_into_files_by_id_range(): void
    {
        foreach (range(1, 7) as $id) {
            $this->insertArticleWithId($id);
        }

        $result = $this->task(perFile: 3, chunk: 2)->run();

        $this->assertSame(['sitemap-articles-1.xml', 'sitemap-articles-2.xml', 'sitemap-articles-3.xml'], $result->fileNames);
        $this->assertSame(7, $result->urlCount);
        $this->assertSame($this->articleUrls([1, 2, 3]), $this->readLocations('sitemap-articles-1.xml'));
        $this->assertSame($this->articleUrls([4, 5, 6]), $this->readLocations('sitemap-articles-2.xml'));
        $this->assertSame($this->articleUrls([7]), $this->readLocations('sitemap-articles-3.xml'));
    }

    #[Test]
    public function it_keeps_file_numbers_and_skips_a_range_without_articles(): void
    {
        foreach ([1, 2, 3, 7] as $id) {
            $this->insertArticleWithId($id);
        }

        $result = $this->task(perFile: 3, chunk: 2)->run();

        $this->assertSame(['sitemap-articles-1.xml', 'sitemap-articles-3.xml'], $result->fileNames);
        $this->assertSame(4, $result->urlCount);
        $this->assertSame(['sitemap-articles-1.xml', 'sitemap-articles-3.xml'], $this->listPublicFiles());
    }

    #[Test]
    public function it_returns_every_id_once_and_in_order_when_the_chunk_is_smaller_than_the_range(): void
    {
        foreach (range(1, 6) as $id) {
            $this->insertArticleWithId($id);
        }

        $result = $this->task(perFile: 6, chunk: 1)->run();

        $this->assertSame(['sitemap-articles-1.xml'], $result->fileNames);
        $this->assertSame($this->articleUrls([1, 2, 3, 4, 5, 6]), $this->readLocations('sitemap-articles-1.xml'));
    }

    #[Test]
    public function it_handles_a_chunk_that_does_not_divide_the_range_evenly(): void
    {
        foreach (range(1, 7) as $id) {
            $this->insertArticleWithId($id);
        }

        $this->task(perFile: 7, chunk: 3)->run();

        $this->assertSame($this->articleUrls(range(1, 7)), $this->readLocations('sitemap-articles-1.xml'));
    }

    #[Test]
    public function it_refuses_a_read_chunk_size_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->task(chunk: 0)->run();
    }

    private function task(int $perFile = 49000, int $chunk = 5000): WriteArticleSitemapsTask
    {
        return $this->sitemapContainer($perFile, $chunk)->get(WriteArticleSitemapsTask::class);
    }

    /**
     * @param list<int> $ids
     * @return list<string>
     */
    private function articleUrls(array $ids): array
    {
        return array_map(static fn(int $id): string => self::BASE . "/article/article-$id", $ids);
    }
}
