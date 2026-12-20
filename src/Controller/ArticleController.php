<?php

declare(strict_types=1);

namespace App\Controller;

use App\Action\ShowArticleAction;
use App\Models\ArticleQuery;
use App\Ship\Http\Controller;
use App\Ship\Http\ErrorPages;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\View\View;

final class ArticleController implements Controller
{
    public function __construct(
        private readonly ShowArticleAction $action,
        private readonly View $view,
        private readonly ErrorPages $errorPages,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $slug = $request->getSlug();
        if ($slug === null) {
            return $this->errorPages->buildNotFound();
        }

        $isReader = !$request->isHead();
        $page = $this->action->run(new ArticleQuery($slug, $isReader));

        if ($page === null) {
            return $this->errorPages->buildNotFound();
        }

        return Response::html(200, $this->view->render('article.tpl', $page));
    }
}
