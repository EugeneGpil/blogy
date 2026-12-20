<?php

declare(strict_types=1);

namespace App\Action;

use App\Models\ArticlePage;
use App\Models\ArticleQuery;
use App\Repository\ArticleRepository;
use App\Task\ArticlePageTask;

final class ShowArticleAction
{
    public function __construct(
        private readonly ArticlePageTask $pageTask,
        private readonly ArticleRepository $articleRepository,
    ) {
    }

    public function run(ArticleQuery $query): ?ArticlePage
    {
        $page = $this->pageTask->run($query->slug);
        if ($page === null) {
            return null;
        }

        if ($query->countsView) {
            $this->articleRepository->incrementViews($page->article->id);
        }

        return $page;
    }
}
