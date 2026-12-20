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

    public function buildArticleUrl(int $id): string
    {
        if ($id < 1) {
            throw new InvalidArgumentException("article id must be positive, got $id");
        }

        return "/article?id=$id";
    }

    public function buildCategoryUrl(string $slug): string
    {
        if ($slug === '') {
            throw new InvalidArgumentException('category slug must not be empty');
        }

        return '/category/' . rawurlencode($slug);
    }
}
