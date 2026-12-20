<?php

declare(strict_types=1);

namespace Tests\Task;

use App\Task\WriteCategorySitemapsTask;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Seo\SitemapTestCase;

final class WriteCategorySitemapsTaskTest extends SitemapTestCase
{
    #[Test]
    public function it_writes_one_file_with_only_the_home_url_when_there_are_no_categories(): void
    {
        $result = $this->task()->run();

        $this->assertSame(['sitemap-categories-1.xml'], $result->fileNames);
        $this->assertSame(1, $result->urlCount);
        $this->assertSame([self::BASE . '/'], $this->readLocations('sitemap-categories-1.xml'));
    }

    #[Test]
    public function it_lists_home_then_categories_in_slug_order(): void
    {
        $this->insertCategory('B', 'b');
        $this->insertCategory('A', 'a');

        $result = $this->task()->run();

        $this->assertSame(['sitemap-categories-1.xml'], $result->fileNames);
        $this->assertSame(3, $result->urlCount);
        $this->assertSame(
            [self::BASE . '/', self::BASE . '/category/a', self::BASE . '/category/b'],
            $this->readLocations('sitemap-categories-1.xml'),
        );
    }

    #[Test]
    public function it_rolls_over_to_a_new_file_and_counts_the_home_url_against_the_limit(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $slug) {
            $this->insertCategory(strtoupper($slug), $slug);
        }

        $result = $this->task(perFile: 3, chunk: 2)->run();

        $this->assertSame(['sitemap-categories-1.xml', 'sitemap-categories-2.xml'], $result->fileNames);
        $this->assertSame(6, $result->urlCount);
        $this->assertSame(
            [self::BASE . '/', self::BASE . '/category/a', self::BASE . '/category/b'],
            $this->readLocations('sitemap-categories-1.xml'),
        );
        $this->assertSame(
            [self::BASE . '/category/c', self::BASE . '/category/d', self::BASE . '/category/e'],
            $this->readLocations('sitemap-categories-2.xml'),
        );
    }

    #[Test]
    public function it_never_puts_more_urls_than_the_limit_in_one_file(): void
    {
        foreach (range(1, 9) as $i) {
            $this->insertCategory("C$i", "c$i");
        }

        $result = $this->task(perFile: 3, chunk: 2)->run();

        $this->assertCount(4, $result->fileNames);
        $total = 0;
        foreach ($result->fileNames as $name) {
            $count = count($this->readLocations($name));
            $this->assertLessThanOrEqual(3, $count, "$name exceeds the limit");
            $total += $count;
        }
        $this->assertSame(10, $total);
        $this->assertSame(10, $result->urlCount);
    }

    #[Test]
    public function it_writes_the_same_content_whatever_the_read_chunk_size(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $slug) {
            $this->insertCategory(strtoupper($slug), $slug);
        }
        $small = $this->task(perFile: 3, chunk: 1)->run();
        $smallFiles = array_map($this->readPublicFile(...), $small->fileNames);

        $large = $this->task(perFile: 3, chunk: 1000)->run();
        $largeFiles = array_map($this->readPublicFile(...), $large->fileNames);

        $this->assertSame($small->fileNames, $large->fileNames);
        $this->assertSame($small->urlCount, $large->urlCount);
        $this->assertSame($smallFiles, $largeFiles);
    }

    #[Test]
    public function it_refuses_a_read_chunk_size_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->task(chunk: 0)->run();
    }

    private function task(int $perFile = 49000, int $chunk = 5000): WriteCategorySitemapsTask
    {
        return $this->sitemapContainer($perFile, $chunk)->get(WriteCategorySitemapsTask::class);
    }
}
