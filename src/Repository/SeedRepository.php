<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\SeedPlan;
use App\Ship\Database\Database;

final class SeedRepository
{
    private const DATETIME_FORMAT = 'Y-m-d H:i:s';
    private const TABLES = ['images', 'article_category', 'articles', 'categories'];

    public function __construct(private readonly Database $database)
    {
    }

    public function hasContent(): bool
    {
        return (int)$this->database->fetchColumn(
            'SELECT EXISTS(SELECT 1 FROM categories) OR EXISTS(SELECT 1 FROM articles) OR EXISTS(SELECT 1 FROM images)',
        ) === 1;
    }

    public function clearAll(): void
    {
        $this->database->execute('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (self::TABLES as $table) {
                $this->database->execute("TRUNCATE TABLE $table");
            }
        } finally {
            $this->database->execute('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public function insertPlan(SeedPlan $plan): void
    {
        $this->database->transaction(static function (Database $database) use ($plan): void {
            $insertCategory = $database->prepare('INSERT INTO categories (name, slug, description) VALUES (?, ?, ?)');
            $insertArticle = $database->prepare(
                'INSERT INTO articles (title, slug, announce, content, views, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            );
            $insertLink = $database->prepare(
                'INSERT INTO article_category (article_id, category_id, published_at, views) VALUES (?, ?, ?, ?)',
            );
            $insertImage = $database->prepare(
                "INSERT INTO images (model_type, model_id, variant, path, width, height) VALUES ('article', ?, ?, ?, ?, ?)",
            );

            $categoryIds = [];
            foreach ($plan->categories as $category) {
                $insertCategory->execute([$category->name, $category->slug, $category->description]);
                $categoryIds[] = $database->lastInsertId();
            }

            foreach ($plan->articles as $article) {
                $publishedAt = $article->publishedAt->format(self::DATETIME_FORMAT);
                $insertArticle->execute([
                    $article->title,
                    $article->slug,
                    $article->announce,
                    $article->content,
                    $article->views,
                    $publishedAt,
                    $publishedAt,
                ]);
                $articleId = $database->lastInsertId();

                foreach ($article->categoryPositions as $position) {
                    $insertLink->execute([$articleId, $categoryIds[$position], $publishedAt, $article->views]);
                }

                foreach ($article->images as $image) {
                    $insertImage->execute([$articleId, $image->variant->value, $image->path, $image->width, $image->height]);
                }
            }
        });
    }
}
