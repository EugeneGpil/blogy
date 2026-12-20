<?php

declare(strict_types=1);

namespace App\Enum;

enum SortDirection: string
{
    case Desc = 'desc';
    case Asc = 'asc';

    public static function fromQuery(?string $value): self
    {
        return $value === self::Asc->value ? self::Asc : self::Desc;
    }

    public function sql(): string
    {
        return match ($this) {
            self::Desc => 'DESC',
            self::Asc => 'ASC',
        };
    }

    public function flip(): self
    {
        return match ($this) {
            self::Desc => self::Asc,
            self::Asc => self::Desc,
        };
    }

    public function isAsc(): bool
    {
        return $this === self::Asc;
    }
}
