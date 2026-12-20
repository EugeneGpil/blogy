<?php

declare(strict_types=1);

namespace App\Seed;

final class ArticleSlugger
{
    private const int MAX_LENGTH = 100;
    private const string FALLBACK = 'article';

    /**
     * @param string $title
     * @param array<string, true> $takenSlugs
     * @return string
     */
    public function createUniqueSlug(string $title, array $takenSlugs): string
    {
        $base = $this->createBase($title);
        if (!isset($takenSlugs[$base])) {
            return $base;
        }

        for ($suffix = 2;; $suffix++) {
            $suffixText = "-$suffix";
            $truncatedBase = rtrim(substr($base, 0, self::MAX_LENGTH - strlen($suffixText)), '-');
            $candidate = $truncatedBase . $suffixText;
            if (!isset($takenSlugs[$candidate])) {
                return $candidate;
            }
        }
    }

    private function createBase(string $title): string
    {
        // Matches a run of characters outside a-z and 0-9, the separator between words: "a--b__c!!" -> a, b, c.
        $words = preg_split('/[^a-z0-9]+/', strtolower($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $slug = rtrim(substr(implode('-', $words), 0, self::MAX_LENGTH), '-');

        return $slug === '' ? self::FALLBACK : $slug;
    }
}
