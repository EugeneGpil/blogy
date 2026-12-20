<?php

declare(strict_types=1);

namespace App\Action;

use App\Models\ArticleCard;
use App\Models\Category;
use App\Models\CategoryPage;
use App\Models\CategoryQuery;
use App\Models\Pagination;
use App\Pagination\CategoryUrlBuilder;
use App\Pagination\Paginator;
use App\Repository\ArticleRepository;
use App\Repository\CategoryRepository;
use App\Seo\SeoMetaBuilder;
use App\Ship\View\SeoMeta;

final class ShowCategoryAction
{
    private const int PER_PAGE = 12;

    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly ArticleRepository $articleRepository,
        private readonly Paginator $paginator,
        private readonly CategoryUrlBuilder $urlBuilder,
        private readonly SeoMetaBuilder $seoBuilder,
    ) {
    }

    public function run(CategoryQuery $query): CategoryPage
    {
        $category = $this->categoryRepository->findBySlugOrFail($query->slug);

        $total = $this->articleRepository->countByCategory($category->id);
        $pagination = $this->paginator->paginate($total, self::PER_PAGE, $query->page);
        if ($total === 0) {
            return $this->buildPage($category, $query, [], $pagination);
        }

        $articles = $this->articleRepository->findPageByCategory(
            $category->id,
            $query->sort,
            $query->direction,
            $pagination->perPage,
            $pagination->offset,
        );

        return $this->buildPage($category, $query, $articles, $pagination);
    }

    /**
     * @param Category $category
     * @param CategoryQuery $query
     * @param list<ArticleCard> $articles
     * @param Pagination $pagination
     * @return CategoryPage
     */
    private function buildPage(Category $category, CategoryQuery $query, array $articles, Pagination $pagination): CategoryPage
    {
        return new CategoryPage(
            $category,
            $query->direction,
            $this->urlBuilder->buildSortLinks($category->slug, $query->sort, $query->direction),
            $articles,
            $pagination,
            $this->urlBuilder->buildPageUrlPrefix($category->slug, $query->sort, $query->direction),
            $this->buildSeo($category, $pagination, $query),
        );
    }

    private function buildSeo(Category $category, Pagination $pagination, CategoryQuery $query): SeoMeta
    {
        if ($query->isDefaultOrder()) {
            return $this->seoBuilder->buildDefaultOrderCategory($category, $pagination);
        }

        return $this->seoBuilder->buildSortedCategory($category, $pagination);
    }
}
