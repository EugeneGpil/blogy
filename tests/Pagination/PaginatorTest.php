<?php

declare(strict_types=1);

namespace Tests\Pagination;

use App\Pagination\Paginator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class PaginatorTest extends ServiceTestCase
{
    /**
     * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: int, 5: list<int>}>
     */
    public static function windows(): array
    {
        return [
            'no items' => [0, 12, 1, 1, 0, [1]],
            'exactly one page' => [12, 12, 1, 1, 0, [1]],
            'one over a page' => [13, 12, 1, 1, 0, [1, 2]],
            'second page' => [13, 12, 2, 2, 12, [1, 2]],
            'past the last page' => [13, 12, 99, 2, 12, [1, 2]],
            'page zero' => [13, 12, 0, 1, 0, [1, 2]],
            'negative page' => [13, 12, -5, 1, 0, [1, 2]],
            'middle of many' => [120, 12, 5, 5, 48, [1, 3, 4, 5, 6, 7, 10]],
            'first of many' => [120, 12, 1, 1, 0, [1, 2, 3, 10]],
            'last of many' => [120, 12, 10, 10, 108, [1, 8, 9, 10]],
            'page three of ten touches the first' => [120, 12, 3, 3, 24, [1, 2, 3, 4, 5, 10]],
            'page four of ten' => [120, 12, 4, 4, 36, [1, 2, 3, 4, 5, 6, 10]],
            'page eight of ten touches the last' => [120, 12, 8, 8, 84, [1, 6, 7, 8, 9, 10]],
            'five pages show all' => [60, 12, 3, 3, 24, [1, 2, 3, 4, 5]],
            'last partial page' => [30, 12, 3, 3, 24, [1, 2, 3]],
        ];
    }

    /**
     * @param list<int> $links
     */
    #[Test]
    #[DataProvider('windows')]
    public function it_computes_the_page_window(int $total, int $perPage, int $requested, int $page, int $offset, array $links): void
    {
        $pagination = $this->paginator()->paginate($total, $perPage, $requested);

        $this->assertSame($page, $pagination->page);
        $this->assertSame($offset, $pagination->offset);
        $this->assertSame($perPage, $pagination->perPage);
        $this->assertSame($links, $pagination->pageLinks);
    }

    #[Test]
    public function it_counts_pages_by_rounding_up(): void
    {
        $this->assertSame(1, $this->paginator()->paginate(0, 12, 1)->pages);
        $this->assertSame(1, $this->paginator()->paginate(12, 12, 1)->pages);
        $this->assertSame(2, $this->paginator()->paginate(13, 12, 1)->pages);
        $this->assertSame(10, $this->paginator()->paginate(120, 12, 1)->pages);
        $this->assertSame(11, $this->paginator()->paginate(121, 12, 1)->pages);
    }

    #[Test]
    public function it_knows_the_neighbours_of_the_first_middle_and_last_page(): void
    {
        $first = $this->paginator()->paginate(36, 12, 1);
        $middle = $this->paginator()->paginate(36, 12, 2);
        $last = $this->paginator()->paginate(36, 12, 3);

        $this->assertFalse($first->hasPrevious());
        $this->assertTrue($first->hasNext());
        $this->assertTrue($middle->hasPrevious());
        $this->assertTrue($middle->hasNext());
        $this->assertTrue($last->hasPrevious());
        $this->assertFalse($last->hasNext());
    }

    #[Test]
    public function it_has_no_neighbours_on_a_single_page(): void
    {
        $pagination = $this->paginator()->paginate(0, 12, 1);

        $this->assertFalse($pagination->hasPrevious());
        $this->assertFalse($pagination->hasNext());
    }

    #[Test]
    public function it_lists_every_link_once_in_ascending_order_within_range(): void
    {
        for ($page = 1; $page <= 12; $page++) {
            $links = $this->paginator()->paginate(144, 12, $page)->pageLinks;

            $this->assertSame($links, array_values(array_unique($links)), "page $page repeats a link");
            $sorted = $links;
            sort($sorted);
            $this->assertSame($sorted, $links, "page $page is not ascending");
            $this->assertContains($page, $links);
            $this->assertContains(1, $links);
            $this->assertContains(12, $links);
            $this->assertGreaterThanOrEqual(1, min($links));
            $this->assertLessThanOrEqual(12, max($links));
        }
    }

    #[Test]
    public function it_does_not_overflow_for_the_largest_inputs(): void
    {
        $pagination = $this->paginator()->paginate(PHP_INT_MAX, 12, PHP_INT_MAX);

        $this->assertSame(768614336404564651, $pagination->pages);
        $this->assertSame(768614336404564651, $pagination->page);
        $this->assertSame(9223372036854775800, $pagination->offset);
        $this->assertContains($pagination->pages, $pagination->pageLinks);
    }

    #[Test]
    public function it_does_not_overflow_for_one_item_per_page_at_the_largest_total(): void
    {
        $pagination = $this->paginator()->paginate(PHP_INT_MAX, 1, PHP_INT_MAX);

        $this->assertSame(PHP_INT_MAX, $pagination->pages);
        $this->assertSame(PHP_INT_MAX, $pagination->page);
        $this->assertSame(PHP_INT_MAX - 1, $pagination->offset);
    }

    #[Test]
    public function it_clamps_a_huge_page_on_a_small_set_to_the_last_page(): void
    {
        $pagination = $this->paginator()->paginate(13, 12, PHP_INT_MAX);

        $this->assertSame(2, $pagination->page);
        $this->assertSame(12, $pagination->offset);
    }

    /**
     * @return array<string, array{0: int, 1: int}>
     */
    public static function invalidArguments(): array
    {
        return [
            'zero per page' => [5, 0],
            'negative per page' => [5, -3],
            'negative total' => [-1, 12],
        ];
    }

    #[Test]
    #[DataProvider('invalidArguments')]
    public function it_rejects_a_non_positive_page_size_and_a_negative_total(int $total, int $perPage): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->paginator()->paginate($total, $perPage, 1);
    }

    private function paginator(): Paginator
    {
        return $this->getService(Paginator::class);
    }
}
