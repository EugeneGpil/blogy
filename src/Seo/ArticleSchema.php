<?php

declare(strict_types=1);

namespace App\Seo;

use App\Ship\View\JsonLd;
use DateTimeImmutable;

final readonly class ArticleSchema implements JsonLd
{
    public function __construct(
        public string $headline,
        public string $description,
        public string $url,
        public ?string $imageUrl,
        public ?DateTimeImmutable $publishedAt,
    ) {
    }

    public function getJsonLdData(): array
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $this->headline,
            'description' => $this->description,
            'mainEntityOfPage' => $this->url,
        ];
        if ($this->publishedAt !== null) {
            $data['datePublished'] = $this->publishedAt->format(DATE_ATOM);
        }
        if ($this->imageUrl !== null) {
            $data['image'] = $this->imageUrl;
        }

        return $data;
    }
}
