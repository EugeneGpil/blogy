<?php

declare(strict_types=1);

namespace App\Models;

final readonly class SortLink
{
    public function __construct(
        public string $label,
        public string $url,
        public bool $isCurrent,
    ) {
    }
}
