<?php

declare(strict_types=1);

namespace App\Ship\Http;

use Closure;

final class Router
{
    private const ALLOWED_METHODS = ['GET', 'HEAD'];

    /**
     * @param array<string, class-string<Controller>> $routes
     * @param Closure(string): Controller $resolveController
     */
    public function __construct(
        private readonly array $routes,
        private readonly Closure $resolveController,
    ) {
    }

    public function dispatch(Request $request): Response
    {
        $controllerClass = $this->routes[$request->getPath()] ?? null;
        if ($controllerClass === null) {
            return Response::notFound();
        }

        if (!in_array($request->getMethod(), self::ALLOWED_METHODS, true)) {
            return Response::methodNotAllowed();
        }

        return ($this->resolveController)($controllerClass)($request);
    }
}
