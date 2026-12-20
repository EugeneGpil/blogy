<?php

declare(strict_types=1);

namespace App\Ship;

final class Debug
{
    private const ENV_KEY = 'APP_DEBUG';
    private const ENABLED_VALUE = '1';

    public function isEnabled(): bool
    {
        return getenv(self::ENV_KEY) === self::ENABLED_VALUE;
    }
}
