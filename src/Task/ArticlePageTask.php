<?php

declare(strict_types=1);

namespace App\Task;

use App\Models\ArticlePage;
use App\Repository\ArticleRepository;
use App\Repository\CategoryRepository;

final class ArticlePageTask
{
    private const int SIMILAR_COUNT = 3;

    public function __construct(
        private readonly ArticleRepository $articleRepository,
        private readonly CategoryRepository $categoryRepository,
    ) {
    }

    public function run(string $slug): ?ArticlePage
    {
        $article = $this->articleRepository->findBySlug($slug);
        if ($article === null) {
            return null;
        }

        $categories = $this->categoryRepository->findByArticleId($article->id);
        if ($categories === []) {
            return new ArticlePage($article, [], []);
        }

        return new ArticlePage(
            $article,
            $categories,
            $this->articleRepository->findSimilar($article->id, self::SIMILAR_COUNT),
        );
    }
}
