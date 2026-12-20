<?php

declare(strict_types=1);

namespace App\Enum;

enum ArticleSort: string
{
    case Date = 'date';
    case Views = 'views';

    public static function fromQuery(?string $value): self
    {
        return $value === self::Views->value ? self::Views : self::Date;
    }

    public function orderBy(SortDirection $direction): string
    {
        $keyword = $direction->sql();

        return match ($this) {
            self::Date => "ac.published_at $keyword, ac.article_id $keyword",
            self::Views => "ac.views $keyword, ac.article_id $keyword",
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Date => 'Latest',
            self::Views => 'Most viewed',
        };
    }
}
