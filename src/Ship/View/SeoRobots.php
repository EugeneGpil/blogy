<?php

declare(strict_types=1);

namespace App\Ship\View;

enum SeoRobots: string
{
    case Index = 'index,follow';
    case NoIndex = 'noindex,follow';
}
