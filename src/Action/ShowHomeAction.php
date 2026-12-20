<?php

declare(strict_types=1);

namespace App\Action;

use App\Models\HomePage;
use App\Repository\ArticleRepository;
use App\Repository\CategoryRepository;
use App\Seo\SeoMetaBuilder;

final class ShowHomeAction
{
    private const int SECTION_ARTICLE_COUNT = 4;

    private const int CATEGORY_LIMIT = 20;

    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly ArticleRepository $articleRepository,
        private readonly SeoMetaBuilder $seoBuilder,
    ) {
    }

    public function run(): HomePage
    {
        $categories = $this->categoryRepository->findWithArticles(self::CATEGORY_LIMIT);

        return new HomePage(
            $this->articleRepository->findLatestByCategories($categories, self::SECTION_ARTICLE_COUNT),
            $this->seoBuilder->buildHome(),
        );
    }
}
