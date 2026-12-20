<?php

declare(strict_types=1);

use App\Ship\Http\ErrorPages;
use App\Ship\Http\Request;
use App\Ship\Http\Response;
use App\Ship\Http\Router;

$container = require dirname(__DIR__) . '/bin/bootstrap.php';

try {
    $response = $container->get(Router::class)->dispatch(Request::fromGlobals());
} catch (Throwable $exception) {
    error_log((string)$exception);
    try {
        $response = $container->get(ErrorPages::class)->buildServerError($exception);
    } catch (Throwable) {
        $response = Response::text(500, 'Server Error');
    }
}

http_response_code($response->status);
foreach ($response->headers as $name => $value) {
    header("$name: $value");
}

echo $response->body;
