<?php

declare(strict_types=1);

namespace App\Controller;

use App\Ship\Http\Controller;
use App\Ship\Http\Request;
use App\Ship\Http\Response;

final class HomeStubController implements Controller
{
    public function __invoke(Request $request): Response
    {
        return Response::text(200, 'Blogy');
    }
}
