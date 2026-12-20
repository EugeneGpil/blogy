<?php

declare(strict_types=1);

namespace App\Controller;

use App\Ship\Http\Controller;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\View\View;

final class HomeStubController implements Controller
{
    public function __construct(private readonly View $view)
    {
    }

    public function __invoke(Request $request): Response
    {
        return Response::html(200, $this->view->render('home.tpl'));
    }
}
