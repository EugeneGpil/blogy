<?php

declare(strict_types=1);

namespace App\Models;

use App\Ship\View\Page;

final readonly class HomePage implements Page
{
    /**
     * @param list<CategoryLatestArticles> $sections
     */
    public function __construct(public array $sections)
    {
    }
}
