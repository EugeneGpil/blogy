<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Enum\SortDirection;
use App\Models\Category;
use App\Models\CategoryPage;
use App\Models\Pagination;
use App\Models\SortLink;
use App\Ship\View\SeoMeta;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CategoryPageTest extends TestCase
{
    #[Test]
    public function it_exposes_what_it_was_built_with(): void
    {
        $category = new Category(3, 'PHP', 'php', 'About');
        $pagination = new Pagination(1, 1, 12, 0, [1]);
        $links = [new SortLink('Latest', '/category?id=3&sort=date&order=asc', true)];

        $seo = SeoMeta::forErrorPage('x');
        $page = new CategoryPage($category, SortDirection::Asc, $links, [], $pagination, '/category?id=3&sort=date&order=desc&page=', $seo);

        $this->assertSame($category, $page->category);
        $this->assertSame(SortDirection::Asc, $page->direction);
        $this->assertSame($links, $page->sortLinks);
        $this->assertSame([], $page->articles);
        $this->assertSame($pagination, $page->pagination);
        $this->assertSame('/category?id=3&sort=date&order=desc&page=', $page->pageUrlPrefix);
        $this->assertSame($seo, $page->seo);
    }
}
