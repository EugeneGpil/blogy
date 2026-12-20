<?php

declare(strict_types=1);

namespace App\Ship\Http;

use Closure;

final class Router
{
    private const ALLOWED_METHODS = ['GET', 'HEAD'];

    /**
     * @param array<string, class-string<Controller>> $routes
     * @param Closure(class-string<Controller>): Controller $resolveController
     * @param ErrorPages $errorPages
     */
    public function __construct(
        private readonly array $routes,
        private readonly Closure $resolveController,
        private readonly ErrorPages $errorPages,
    ) {
    }

    public function dispatch(Request $request): Response
    {
        $controllerClass = $this->routes[$request->getPath()] ?? null;
        if ($controllerClass === null) {
            return $this->errorPages->buildNotFound();
        }

        if (!in_array($request->getMethod(), self::ALLOWED_METHODS, true)) {
            return $this->errorPages->buildMethodNotAllowed(self::ALLOWED_METHODS);
        }

        return ($this->resolveController)($controllerClass)($request);
    }
}
