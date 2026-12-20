<?php

declare(strict_types=1);

namespace App\Ship\Http;

use RuntimeException;

final class SiteUrl
{
    private const ENV_KEY = 'APP_URL';

    public function absolute(string $path): string
    {
        $base = getenv(self::ENV_KEY);
        if (!is_string($base) || trim($base) === '') {
            throw new RuntimeException(self::ENV_KEY . ' must be set to the public site address');
        }

        return rtrim($base, '/') . $path;
    }
}
