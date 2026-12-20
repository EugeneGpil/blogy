<?php

declare(strict_types=1);

namespace App\Ship\View;

final readonly class ErrorPage implements Page
{
    public function __construct(
        public int $status,
        public string $heading,
        public string $detail,
        public SeoMeta $seo,
    ) {
    }
}
