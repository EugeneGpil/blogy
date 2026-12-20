<?php

declare(strict_types=1);

namespace App\Controller;

use App\Action\ShowHomeAction;
use App\Ship\Http\Controller;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\View\View;

final class HomeController implements Controller
{
    public function __construct(
        private readonly ShowHomeAction $action,
        private readonly View $view,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        return Response::html(200, $this->view->render('home.tpl', $this->action->run()));
    }
}
