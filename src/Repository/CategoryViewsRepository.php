<?php

declare(strict_types=1);

namespace App\Repository;

use App\Ship\Database\Database;

final class CategoryViewsRepository
{
    public function __construct(private readonly Database $database)
    {
    }

    public function findMaxArticleId(): int
    {
        return (int)$this->database->fetchColumn('SELECT COALESCE(MAX(id), 0) FROM articles');
    }

    public function syncRange(int $afterArticleId, int $throughArticleId): int
    {
        return $this->database->execute(
            'UPDATE article_category ac
            JOIN articles a ON a.id = ac.article_id
            SET ac.views = a.views
            WHERE ac.article_id > ? AND ac.article_id <= ? AND ac.views <> a.views',
            [$afterArticleId, $throughArticleId],
        );
    }
}
