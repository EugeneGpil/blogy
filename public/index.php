<?php

declare(strict_types=1);

use App\Ship\Http\ExceptionHandler;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\Http\Router;

$container = require dirname(__DIR__) . '/bin/bootstrap.php';

try {
    $response = $container->get(Router::class)->dispatch(Request::fromGlobals());
} catch (Throwable $exception) {
    try {
        $response = $container->get(ExceptionHandler::class)->toResponse($exception);
    } catch (Throwable) {
        $response = Response::text(500, 'Server Error');
    }
}

http_response_code($response->status);
foreach ($response->headers as $name => $value) {
    header("$name: $value");
}

echo $response->body;
