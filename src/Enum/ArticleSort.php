<?php

declare(strict_types=1);

namespace App\Enum;

enum ArticleSort: string
{
    case Date = 'date';
    case Views = 'views';

    public function orderBy(): string
    {
        return match ($this) {
            self::Date => 'ac.published_at DESC, ac.article_id DESC',
            self::Views => 'ac.views DESC, ac.article_id DESC',
        };
    }
}
