<?php

declare(strict_types=1);

namespace App\Task;

use App\Models\ArticlePage;
use App\Repository\ArticleRepository;
use App\Repository\CategoryRepository;
use App\Seo\SeoMetaBuilder;

final class ArticlePageTask
{
    private const int SIMILAR_COUNT = 4;
    private const int SIMILAR_MAX_CATEGORIES = 10;

    public function __construct(
        private readonly ArticleRepository $articleRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly SeoMetaBuilder $seoBuilder,
    ) {
    }

    public function run(string $slug): ArticlePage
    {
        $article = $this->articleRepository->findBySlugOrFail($slug);

        $seo = $this->seoBuilder->buildArticle($article);

        $categories = $this->categoryRepository->findByArticleId($article->id);
        if ($categories === []) {
            return new ArticlePage($article, [], [], $seo);
        }

        return new ArticlePage(
            $article,
            $categories,
            $this->articleRepository->findSimilar(
                $article->id,
                array_slice($categories, 0, self::SIMILAR_MAX_CATEGORIES),
                self::SIMILAR_COUNT,
            ),
            $seo,
        );
    }
}
