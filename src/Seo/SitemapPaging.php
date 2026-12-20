<?php

declare(strict_types=1);

namespace App\Seo;

use InvalidArgumentException;

final class SitemapPaging
{
    public const int FIRST_PAGE = 1;
    public const int URLS_PER_FILE = 49000;
    public const int READ_CHUNK_SIZE = 5000;

    public function __construct(private readonly int $urlsPerFile = self::URLS_PER_FILE)
    {
        if ($urlsPerFile < 1) {
            throw new InvalidArgumentException("urls per file must be at least 1, got $urlsPerFile");
        }
    }

    public function getUrlsPerFile(): int
    {
        return $this->urlsPerFile;
    }

    public function countPages(int $count): int
    {
        return $this->divideUp($count);
    }

    public function countPagesUpToId(int $lastId): int
    {
        return $this->divideUp($lastId);
    }

    public function getOffset(int $page): int
    {
        return ($page - self::FIRST_PAGE) * $this->urlsPerFile;
    }

    public function getAfterId(int $page): int
    {
        return ($page - self::FIRST_PAGE) * $this->urlsPerFile;
    }

    public function getThroughId(int $page): int
    {
        return $page * $this->urlsPerFile;
    }

    private function divideUp(int $value): int
    {
        return intdiv($value + $this->urlsPerFile - 1, $this->urlsPerFile);
    }
}
