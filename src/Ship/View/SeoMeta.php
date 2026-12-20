<?php

declare(strict_types=1);

namespace App\Ship\View;

final readonly class SeoMeta
{
    private function __construct(
        public string $title,
        public string $description,
        public ?string $canonicalUrl,
        public SeoRobots $robots,
        public SeoType $type,
        public ?string $imageUrl,
        public ?int $imageWidth,
        public ?int $imageHeight,
        public ?string $prevUrl,
        public ?string $nextUrl,
        public ?JsonLd $schema,
    ) {
    }

    public static function indexable(
        string $title,
        string $description,
        string $canonicalUrl,
        SeoType $type = SeoType::Website,
        ?string $imageUrl = null,
        ?int $imageWidth = null,
        ?int $imageHeight = null,
        ?string $prevUrl = null,
        ?string $nextUrl = null,
        ?JsonLd $schema = null,
    ): self {
        return new self(
            title: $title,
            description: $description,
            canonicalUrl: $canonicalUrl,
            robots: SeoRobots::Index,
            type: $type,
            imageUrl: $imageUrl,
            imageWidth: $imageWidth,
            imageHeight: $imageHeight,
            prevUrl: $prevUrl,
            nextUrl: $nextUrl,
            schema: $schema,
        );
    }

    public static function sortedVariant(string $title, string $description, string $canonicalUrl): self
    {
        return new self(
            title: $title,
            description: $description,
            canonicalUrl: $canonicalUrl,
            robots: SeoRobots::NoIndex,
            type: SeoType::Website,
            imageUrl: null,
            imageWidth: null,
            imageHeight: null,
            prevUrl: null,
            nextUrl: null,
            schema: null,
        );
    }

    public static function forErrorPage(string $title): self
    {
        return new self(
            title: $title,
            description: '',
            canonicalUrl: null,
            robots: SeoRobots::NoIndex,
            type: SeoType::Website,
            imageUrl: null,
            imageWidth: null,
            imageHeight: null,
            prevUrl: null,
            nextUrl: null,
            schema: null,
        );
    }
}
