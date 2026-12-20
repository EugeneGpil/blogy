<?php

declare(strict_types=1);

namespace App\Controller;

use App\Action\ShowCategoryAction;
use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use App\Models\CategoryQuery;
use App\Ship\Http\Controller;
use App\Ship\Http\ErrorPages;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\View\View;

final class CategoryController implements Controller
{
    public function __construct(
        private readonly ShowCategoryAction $action,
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

        $page = $this->action->run(new CategoryQuery(
            $slug,
            ArticleSort::fromQuery($request->getString('sort')),
            SortDirection::fromQuery($request->getString('order')),
            $request->getPageNumber(),
        ));
        if ($page === null) {
            return $this->errorPages->buildNotFound();
        }

        return Response::html(200, $this->view->render('category.tpl', $page));
    }
}
