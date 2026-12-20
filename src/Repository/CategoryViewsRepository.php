<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

final class CategoryViewsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findMaxArticleId(): int
    {
        $statement = $this->pdo->prepare('SELECT COALESCE(MAX(id), 0) FROM articles');
        $statement->execute();

        return (int)$statement->fetchColumn();
    }

    public function syncRange(int $afterArticleId, int $throughArticleId): int
    {
        $statement = $this->pdo->prepare(
            'UPDATE article_category ac
            JOIN articles a ON a.id = ac.article_id
            SET ac.views = a.views
            WHERE ac.article_id > ? AND ac.article_id <= ? AND ac.views <> a.views',
        );
        $statement->bindValue(1, $afterArticleId, PDO::PARAM_INT);
        $statement->bindValue(2, $throughArticleId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount();
    }
}
