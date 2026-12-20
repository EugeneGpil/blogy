<?php

declare(strict_types=1);

namespace App\Repository;

use App\Factory\CategoryFactory;
use App\Models\Category;
use App\Ship\Database\Database;
use App\Ship\Http\NotFoundException;

final class CategoryRepository
{
    public function __construct(
        private readonly Database $database,
        private readonly CategoryFactory $categoryFactory,
    ) {
    }

    public function countAll(): int
    {
        return (int)$this->database->fetchColumn('SELECT COUNT(*) FROM categories');
    }

    /**
     * @param int $limit
     * @param int $offset
     * @return list<string>
     */
    public function findSlugsPage(int $limit, int $offset): array
    {
        $rows = $this->database->fetchAll(
            'SELECT slug FROM categories ORDER BY slug LIMIT ? OFFSET ?',
            [$limit, $offset],
        );

        return array_map(static fn(array $row): string => (string)$row['slug'], $rows);
    }

    public function findBySlugOrFail(string $slug): Category
    {
        $row = $this->database->fetchOne(
            'SELECT id, name, slug, description FROM categories WHERE slug = ?',
            [$slug],
        );
        if ($row === null) {
            throw new NotFoundException('Category not found');
        }

        return $this->buildCategory($row);
    }

    /**
     * @param int $articleId
     * @return list<Category>
     */
    public function findByArticleId(int $articleId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT c.id, c.name, c.slug, c.description
            FROM article_category ac
            JOIN categories c ON c.id = ac.category_id
            WHERE ac.article_id = ?
            ORDER BY c.name, c.id',
            [$articleId],
        );

        return array_map($this->buildCategory(...), $rows);
    }

    /**
     * @param int $limit
     * @return list<Category>
     */
    public function findWithArticles(int $limit): array
    {
        $rows = $this->database->fetchAll(
            'SELECT c.id, c.name, c.slug, c.description
            FROM categories c
            WHERE EXISTS (SELECT 1 FROM article_category ac WHERE ac.category_id = c.id)
            ORDER BY c.id
            LIMIT ?',
            [$limit],
        );

        return array_map($this->buildCategory(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @return Category
     */
    private function buildCategory(array $row): Category
    {
        return $this->categoryFactory->create(
            (int)$row['id'],
            (string)$row['name'],
            (string)$row['slug'],
            (string)$row['description'],
        );
    }
}
