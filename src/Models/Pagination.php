<?php

declare(strict_types=1);

namespace App\Models;

final readonly class Pagination
{
    /**
     * @param list<int> $pageLinks
     */
    public function __construct(
        public int $page,
        public int $pages,
        public int $perPage,
        public int $offset,
        public array $pageLinks,
    ) {
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pages;
    }
}
