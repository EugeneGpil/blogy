<?php

declare(strict_types=1);

namespace App\Ship\Http;

use Closure;

final class Router
{
    private const array ALLOWED_METHODS = ['GET', 'HEAD'];
    private const string SLUG_SUFFIX = '/{slug}';
    private const int MAX_SLUG_LENGTH = 100;

    /** @var array<string, class-string<Controller>> */
    private readonly array $exactRoutes;

    /** @var array<string, class-string<Controller>> */
    private readonly array $slugRoutes;

    /**
     * @param array<string, class-string<Controller>> $routes
     * @param Closure(class-string<Controller>): Controller $resolveController
     * @param ErrorPages $errorPages
     */
    public function __construct(
        array $routes,
        private readonly Closure $resolveController,
        private readonly ErrorPages $errorPages,
    ) {
        $exactRoutes = [];
        $slugRoutes = [];
        foreach ($routes as $pattern => $controllerClass) {
            if (!str_ends_with($pattern, self::SLUG_SUFFIX)) {
                $exactRoutes[$pattern] = $controllerClass;
                continue;
            }

            $prefix = substr($pattern, 0, -strlen(self::SLUG_SUFFIX)) . '/';
            $slugRoutes[$prefix] = $controllerClass;
        }
        $this->exactRoutes = $exactRoutes;
        $this->slugRoutes = $slugRoutes;
    }

    public function dispatch(Request $request): Response
    {
        $path = $request->getPath();
        $exactClass = $this->exactRoutes[$path] ?? null;
        if ($exactClass !== null) {
            return $this->invoke($exactClass, $request);
        }

        foreach ($this->slugRoutes as $prefix => $controllerClass) {
            if (!str_starts_with($path, $prefix)) {
                continue;
            }

            $slug = substr($path, strlen($prefix));
            if (!$this->isValidSlug($slug)) {
                continue;
            }

            return $this->invoke($controllerClass, $request->withSlug($slug));
        }

        return $this->errorPages->buildNotFound();
    }

    /**
     * @param class-string<Controller> $controllerClass
     * @param Request $request
     * @return Response
     */
    private function invoke(string $controllerClass, Request $request): Response
    {
        if (!in_array($request->getMethod(), self::ALLOWED_METHODS, true)) {
            return $this->errorPages->buildMethodNotAllowed(self::ALLOWED_METHODS);
        }

        return ($this->resolveController)($controllerClass)($request);
    }

    private function isValidSlug(string $slug): bool
    {
        if (strlen($slug) > self::MAX_SLUG_LENGTH) {
            return false;
        }

        // Matches lower-case words joined by single hyphens: "php-8" -> match; "Php", "a_b", "a--b", "-a" -> no match.
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) === 1;
    }
}
