<?php

declare(strict_types=1);

namespace App\Models;

use App\Ship\View\Page;
use App\Ship\View\SeoMeta;

final readonly class HomePage implements Page
{
    /**
     * @param list<CategoryLatestArticles> $sections
     * @param SeoMeta $seo
     */
    public function __construct(public array $sections, public SeoMeta $seo)
    {
    }
}
