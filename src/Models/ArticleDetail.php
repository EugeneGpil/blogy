<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class ArticleDetail
{
    public function __construct(
        public int $id,
        public string $slug,
        public string $title,
        public string $announce,
        public string $content,
        public int $views,
        public ?DateTimeImmutable $publishedAt,
        public ArticleImages $images,
    ) {
    }

    /**
     * @return list<string>
     */
    public function splitParagraphs(): array
    {
        // Matches a line break followed by a blank line, any line ending style: "a\r\n\r\nb" -> two parts, "a" and "b".
        $parts = preg_split('/\R\s*\R/', $this->content);
        $trimmed = array_map(trim(...), $parts === false ? [] : $parts);

        return array_values(array_filter($trimmed, static fn(string $part): bool => $part !== ''));
    }
}
