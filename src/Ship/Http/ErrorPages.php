<?php

declare(strict_types=1);

namespace App\Ship\Http;

use App\Ship\Debug;
use App\Ship\View\ErrorPage;
use App\Ship\View\SeoMeta;
use App\Ship\View\View;
use Throwable;

final class ErrorPages
{
    private const TEMPLATE = 'error.tpl';

    public function __construct(
        private readonly View $view,
        private readonly Debug $debug,
    ) {
    }

    public function buildNotFound(): Response
    {
        return $this->buildResponse($this->buildPage(404, 'Page not found', ''));
    }

    /**
     * @param list<string> $allowedMethods
     * @return Response
     */
    public function buildMethodNotAllowed(array $allowedMethods): Response
    {
        return $this->buildResponse(
            $this->buildPage(405, 'Method not allowed', ''),
            ['Allow' => implode(', ', $allowedMethods)],
        );
    }

    public function buildServerError(Throwable $exception): Response
    {
        $detail = $this->debug->isEnabled() ? $exception->getMessage() : '';

        try {
            return $this->buildResponse($this->buildPage(500, 'Server error', $detail));
        } catch (Throwable) {
            // a broken view must not be asked to render its own failure again
            return Response::text(500, 'Server Error');
        }
    }

    private function buildPage(int $status, string $heading, string $detail): ErrorPage
    {
        return new ErrorPage($status, $heading, $detail, SeoMeta::forErrorPage("$heading - Blogy"));
    }

    /**
     * @param ErrorPage $page
     * @param array<string, string> $headers
     * @return Response
     */
    private function buildResponse(ErrorPage $page, array $headers = []): Response
    {
        return Response::html($page->status, $this->view->render(self::TEMPLATE, $page), $headers);
    }
}
