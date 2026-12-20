<?php

declare(strict_types=1);

namespace Tests\Pagination;

use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use App\Models\SortLink;
use App\Pagination\CategoryUrlBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class CategoryUrlBuilderTest extends ServiceTestCase
{
    #[Test]
    public function it_builds_one_link_per_sort_with_fixed_labels(): void
    {
        $links = $this->builder()->buildSortLinks('travel', ArticleSort::Date, SortDirection::Desc);

        $this->assertSame(['Latest', 'Most viewed'], array_map(static fn(SortLink $link): string => $link->label, $links));
    }

    #[Test]
    public function it_flips_the_direction_of_the_current_sort_and_resets_the_other_to_descending(): void
    {
        $links = $this->builder()->buildSortLinks('travel', ArticleSort::Date, SortDirection::Desc);

        $this->assertTrue($links[0]->isCurrent);
        $this->assertSame('/category/travel?sort=date&order=asc', $links[0]->url);
        $this->assertFalse($links[1]->isCurrent);
        $this->assertSame('/category/travel?sort=views&order=desc', $links[1]->url);
    }

    #[Test]
    public function it_flips_an_ascending_current_sort_back_to_descending(): void
    {
        $links = $this->builder()->buildSortLinks('travel', ArticleSort::Views, SortDirection::Asc);

        $this->assertFalse($links[0]->isCurrent);
        $this->assertSame('/category/travel?sort=date&order=desc', $links[0]->url);
        $this->assertTrue($links[1]->isCurrent);
        $this->assertSame('/category/travel?sort=views&order=desc', $links[1]->url);
    }

    #[Test]
    public function it_marks_exactly_one_sort_link_as_current(): void
    {
        foreach (ArticleSort::cases() as $sort) {
            foreach (SortDirection::cases() as $direction) {
                $links = $this->builder()->buildSortLinks('travel', $sort, $direction);

                $this->assertCount(1, array_filter($links, static fn(SortLink $link): bool => $link->isCurrent));
            }
        }
    }

    #[Test]
    public function it_never_puts_a_page_into_a_sort_link(): void
    {
        foreach ($this->builder()->buildSortLinks('cooking', ArticleSort::Views, SortDirection::Desc) as $link) {
            $this->assertStringNotContainsString('page', $link->url);
            $this->assertStringStartsWith('/category/cooking?', $link->url);
        }
    }

    /**
     * @return array<string, array{0: string, 1: ArticleSort, 2: SortDirection, 3: string}>
     */
    public static function prefixes(): array
    {
        return [
            'date desc' => ['travel', ArticleSort::Date, SortDirection::Desc, '/category/travel?sort=date&order=desc&page='],
            'date asc' => ['travel', ArticleSort::Date, SortDirection::Asc, '/category/travel?sort=date&order=asc&page='],
            'views desc' => ['cooking', ArticleSort::Views, SortDirection::Desc, '/category/cooking?sort=views&order=desc&page='],
            'views asc' => ['travel', ArticleSort::Views, SortDirection::Asc, '/category/travel?sort=views&order=asc&page='],
            'slug is percent-encoded' => ['a b/c', ArticleSort::Date, SortDirection::Desc, '/category/a%20b%2Fc?sort=date&order=desc&page='],
        ];
    }

    #[Test]
    #[DataProvider('prefixes')]
    public function it_builds_the_page_url_prefix_keeping_sort_and_order(
        string $slug,
        ArticleSort $sort,
        SortDirection $direction,
        string $expected,
    ): void {
        $this->assertSame($expected, $this->builder()->buildPageUrlPrefix($slug, $sort, $direction));
    }

    private function builder(): CategoryUrlBuilder
    {
        return $this->getService(CategoryUrlBuilder::class);
    }
}
