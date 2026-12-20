<?php

declare(strict_types=1);

namespace Tests\Seo;

use App\Seo\SitemapPaging;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SitemapPagingTest extends TestCase
{
    #[Test]
    public function it_uses_the_protocol_friendly_defaults(): void
    {
        $this->assertSame(49000, SitemapPaging::URLS_PER_FILE);
        $this->assertSame(5000, SitemapPaging::READ_CHUNK_SIZE);
        $this->assertSame(1, SitemapPaging::FIRST_PAGE);
        $this->assertSame(49000, (new SitemapPaging())->getUrlsPerFile());
    }

    /**
     * @return array<string, array{0: int, 1: int}>
     */
    public static function pageCounts(): array
    {
        return [
            'none' => [0, 0],
            'one' => [1, 1],
            'exactly one full file' => [49000, 1],
            'one over a full file' => [49001, 2],
            'exactly two full files' => [98000, 2],
            'one over two full files' => [98001, 3],
        ];
    }

    #[Test]
    #[DataProvider('pageCounts')]
    public function it_counts_the_files_needed_for_a_count_of_urls(int $count, int $expected): void
    {
        $this->assertSame($expected, (new SitemapPaging())->countPages($count));
    }

    #[Test]
    #[DataProvider('pageCounts')]
    public function it_counts_the_files_needed_for_the_highest_id(int $lastId, int $expected): void
    {
        $this->assertSame($expected, (new SitemapPaging())->countPagesUpToId($lastId));
    }

    #[Test]
    public function it_gives_the_id_range_of_each_file(): void
    {
        $paging = new SitemapPaging();

        $this->assertSame(0, $paging->getAfterId(1));
        $this->assertSame(49000, $paging->getThroughId(1));
        $this->assertSame(49000, $paging->getAfterId(2));
        $this->assertSame(98000, $paging->getThroughId(2));
    }

    #[Test]
    public function it_gives_the_row_offset_of_each_file(): void
    {
        $paging = new SitemapPaging(3);

        $this->assertSame(0, $paging->getOffset(1));
        $this->assertSame(3, $paging->getOffset(2));
        $this->assertSame(6, $paging->getOffset(3));
    }

    #[Test]
    public function it_follows_a_custom_size_per_file(): void
    {
        $paging = new SitemapPaging(3);

        $this->assertSame(3, $paging->getUrlsPerFile());
        $this->assertSame(3, $paging->countPages(7));
        $this->assertSame(2, $paging->countPages(6));
        $this->assertSame(3, $paging->countPagesUpToId(7));
        $this->assertSame(3, $paging->getThroughId(1));
        $this->assertSame(3, $paging->getAfterId(2));
        $this->assertSame(6, $paging->getThroughId(2));
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function invalidSizes(): array
    {
        return ['zero' => [0], 'negative' => [-5]];
    }

    #[Test]
    #[DataProvider('invalidSizes')]
    public function it_refuses_a_file_size_below_one(int $size): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SitemapPaging($size);
    }
}
