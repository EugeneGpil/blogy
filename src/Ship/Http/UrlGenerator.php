<?php

declare(strict_types=1);

namespace App\Ship\Http;

use InvalidArgumentException;

final class UrlGenerator
{
    public function buildHomeUrl(): string
    {
        return '/';
    }

    public function buildArticleUrl(string $slug): string
    {
        if ($slug === '') {
            throw new InvalidArgumentException('article slug must not be empty');
        }

        return '/article/' . rawurlencode($slug);
    }

    public function buildCategoryUrl(string $slug): string
    {
        if ($slug === '') {
            throw new InvalidArgumentException('category slug must not be empty');
        }

        return '/category/' . rawurlencode($slug);
    }
}
