<?php

declare(strict_types=1);

namespace App\Ship\Http;

use Throwable;

final class ExceptionHandler
{
    public function __construct(private readonly ErrorPages $errorPages)
    {
    }

    public function toResponse(Throwable $exception): Response
    {
        if ($exception instanceof NotFoundException) {
            return $this->errorPages->buildNotFound();
        }

        error_log((string)$exception);

        return $this->errorPages->buildServerError($exception);
    }
}
