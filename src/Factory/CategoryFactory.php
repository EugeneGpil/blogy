<?php

declare(strict_types=1);

namespace App\Factory;

use App\Models\Category;

final class CategoryFactory
{
    public function create(int $id, string $name, string $slug, string $description): Category
    {
        return new Category(
            id: $id,
            name: $name,
            slug: $slug,
            description: $description,
        );
    }
}
