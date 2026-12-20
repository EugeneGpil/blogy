<?php

declare(strict_types=1);

use App\Controller\ArticleController;
use App\Controller\CategoryController;
use App\Controller\HomeController;

return [
    '/' => HomeController::class,
    '/article/{slug}' => ArticleController::class,
    '/category/{slug}' => CategoryController::class,
];
