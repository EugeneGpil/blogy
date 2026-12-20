<?php

declare(strict_types=1);

namespace App\Pagination;

use App\Models\Pagination;
use InvalidArgumentException;

final class Paginator
{
    private const int WINDOW_RADIUS = 2;

    public function paginate(int $total, int $perPage, int $requestedPage): Pagination
    {
        if ($perPage < 1 || $total < 0) {
            throw new InvalidArgumentException("invalid pagination input: total $total, per page $perPage");
        }

        $hasRemainder = $total % $perPage > 0;
        $pages = max(1, intdiv($total, $perPage) + ($hasRemainder ? 1 : 0));
        $page = min(max($requestedPage, 1), $pages);

        return new Pagination(
            page: $page,
            pages: $pages,
            perPage: $perPage,
            offset: ($page - 1) * $perPage,
            pageLinks: $this->buildPageLinks($page, $pages),
        );
    }

    /**
     * @param int $page
     * @param int $pages
     * @return list<int>
     */
    private function buildPageLinks(int $page, int $pages): array
    {
        $first = max(1, $page - self::WINDOW_RADIUS);
        $isNearEnd = $pages - $page <= self::WINDOW_RADIUS;
        $last = $isNearEnd ? $pages : $page + self::WINDOW_RADIUS;
        $links = range($first, $last);

        if ($first > 1) {
            array_unshift($links, 1);
        }
        if ($last < $pages) {
            $links[] = $pages;
        }

        return $links;
    }
}
