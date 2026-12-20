<?php

declare(strict_types=1);

namespace App\Models;

final readonly class SitemapWriteResult
{
    /**
     * @param list<string> $fileNames
     * @param int $urlCount
     */
    public function __construct(
        public array $fileNames,
        public int $urlCount,
    ) {
    }
}
