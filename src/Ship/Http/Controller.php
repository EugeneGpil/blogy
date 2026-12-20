<?php

declare(strict_types=1);

namespace App\Ship\Http;

interface Controller
{
    public function __invoke(Request $request): Response;
}
