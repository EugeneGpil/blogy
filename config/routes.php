<?php

declare(strict_types=1);

use App\Controller\CategoryController;
use App\Controller\HomeController;

return [
    '/' => HomeController::class,
    '/category/{slug}' => CategoryController::class,
];
