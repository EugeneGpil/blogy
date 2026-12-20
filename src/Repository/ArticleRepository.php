<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\ArticleSort;
use App\Enum\SortDirection;
use App\Factory\ArticleFactory;
use App\Models\ArticleCard;
use App\Models\ArticleDetail;
use App\Models\Category;
use App\Models\CategoryLatestArticles;
use App\Ship\Database\Database;
use App\Ship\Http\NotFoundException;
use InvalidArgumentException;

final class ArticleRepository
{
    private const int SIMILAR_CANDIDATES_PER_CATEGORY = 200;

    // The dm_*, df_*, mm_*, mf_* aliases are read by ArticleFactory::createImages().
    private const string IMAGE_COLUMNS = 'dm.path AS dm_path, dm.width AS dm_width, dm.height AS dm_height,
        df.path AS df_path, df.width AS df_width, df.height AS df_height,
        mm.path AS mm_path, mm.width AS mm_width, mm.height AS mm_height,
        mf.path AS mf_path, mf.width AS mf_width, mf.height AS mf_height';

    private const string MODEL_TYPE_ARTICLE = 'article';

    private const string IMAGE_JOINS = "LEFT JOIN images dm ON dm.model_type = '" . self::MODEL_TYPE_ARTICLE . "' AND dm.model_id = a.id AND dm.variant = 'desktop.modern'
        LEFT JOIN images df ON df.model_type = '" . self::MODEL_TYPE_ARTICLE . "' AND df.model_id = a.id AND df.variant = 'desktop.fallback'
        LEFT JOIN images mm ON mm.model_type = '" . self::MODEL_TYPE_ARTICLE . "' AND mm.model_id = a.id AND mm.variant = 'mobile.modern'
        LEFT JOIN images mf ON mf.model_type = '" . self::MODEL_TYPE_ARTICLE . "' AND mf.model_id = a.id AND mf.variant = 'mobile.fallback'";

    public function __construct(
        private readonly Database $database,
        private readonly ArticleFactory $articleFactory,
    ) {
    }

    public function incrementViews(int $id): int
    {
        return $this->database->execute('UPDATE articles SET views = views + 1 WHERE id = ?', [$id]);
    }

    public function findMaxId(): int
    {
        return (int)$this->database->fetchColumn('SELECT COALESCE(MAX(id), 0) FROM articles');
    }

    /**
     * @param int $afterId
     * @param int $throughId
     * @return list<string>
     */
    public function findSlugsByIdRange(int $afterId, int $throughId): array
    {
        $rows = $this->database->fetchAll(
            'SELECT slug FROM articles WHERE id > ? AND id <= ? ORDER BY id',
            [$afterId, $throughId],
        );

        return array_map(static fn(array $row): string => (string)$row['slug'], $rows);
    }

    public function findBySlugOrFail(string $slug): ArticleDetail
    {
        $row = $this->database->fetchOne(
            'SELECT a.id, a.slug, a.title, a.announce, a.content, a.views,
                (SELECT MAX(published_at) FROM article_category WHERE article_id = a.id) AS published_at,
                ' . self::IMAGE_COLUMNS . '
            FROM articles a
            ' . self::IMAGE_JOINS . '
            WHERE a.slug = ?',
            [$slug],
        );
        if ($row === null) {
            throw new NotFoundException('Article not found');
        }

        return $this->articleFactory->createDetail($row);
    }

    public function countByCategory(int $categoryId): int
    {
        return (int)$this->database->fetchColumn(
            'SELECT COUNT(*) FROM article_category WHERE category_id = ?',
            [$categoryId],
        );
    }

    /**
     * @return list<ArticleCard>
     */
    public function findPageByCategory(
        int $categoryId,
        ArticleSort $sort,
        SortDirection $direction,
        int $limit,
        int $offset,
    ): array {
        if ($limit < 1 || $offset < 0) {
            throw new InvalidArgumentException("invalid page window: limit $limit, offset $offset");
        }

        $rows = $this->database->fetchAll(
            'SELECT a.id, a.slug, a.title, a.announce, ac.published_at,
                ' . self::IMAGE_COLUMNS . '
            FROM (
                SELECT ac.article_id
                FROM article_category ac
                WHERE ac.category_id = ?
                ORDER BY ' . $sort->orderBy($direction) . '
                LIMIT ? OFFSET ?
            ) p
            JOIN article_category ac ON ac.category_id = ? AND ac.article_id = p.article_id
            JOIN articles a ON a.id = p.article_id
            ' . self::IMAGE_JOINS . '
            ORDER BY ' . $sort->orderBy($direction),
            [$categoryId, $limit, $offset, $categoryId],
        );

        return array_map($this->articleFactory->createCard(...), $rows);
    }

    /**
     * @param int $articleId
     * @param list<Category> $categories
     * @param int $limit
     * @return list<ArticleCard>
     */
    public function findSimilar(int $articleId, array $categories, int $limit): array
    {
        if ($categories === []) {
            return [];
        }

        // One LIMIT per category branch: the database must never read or sort a whole large category.
        $branch = '(SELECT article_id, published_at
            FROM article_category
            WHERE category_id = ? AND article_id <> ?
            ORDER BY published_at DESC, article_id DESC
            LIMIT ?)';
        $params = [];
        foreach ($categories as $category) {
            $params[] = $category->id;
            $params[] = $articleId;
            $params[] = self::SIMILAR_CANDIDATES_PER_CATEGORY;
        }
        $params[] = $limit;

        $rows = $this->database->fetchAll(
            'SELECT a.id, a.slug, a.title, a.announce, s.published_at,
                ' . self::IMAGE_COLUMNS . '
            FROM (
                SELECT r.article_id, COUNT(*) AS shared, MAX(r.published_at) AS published_at
                FROM (
                    ' . implode(' UNION ALL ', array_fill(0, count($categories), $branch)) . '
                ) r
                GROUP BY r.article_id
                ORDER BY shared DESC, published_at DESC, r.article_id DESC
                LIMIT ?
            ) s
            JOIN articles a ON a.id = s.article_id
            ' . self::IMAGE_JOINS . '
            ORDER BY s.shared DESC, s.published_at DESC, s.article_id DESC',
            $params,
        );

        return array_map($this->articleFactory->createCard(...), $rows);
    }

    /**
     * @param list<Category> $categories
     * @param int $perCategory
     * @return list<CategoryLatestArticles>
     */
    public function findLatestByCategories(array $categories, int $perCategory): array
    {
        if ($categories === []) {
            return [];
        }

        $branch = '(SELECT category_id, article_id, published_at
            FROM article_category
            WHERE category_id = ?
            ORDER BY published_at DESC, article_id DESC
            LIMIT ?)';
        $params = [];
        foreach ($categories as $category) {
            $params[] = $category->id;
            $params[] = $perCategory;
        }

        $rows = $this->database->fetchAll(
            'SELECT r.category_id, a.id, a.slug, a.title, a.announce, r.published_at,
                ' . self::IMAGE_COLUMNS . '
            FROM (
                ' . implode(' UNION ALL ', array_fill(0, count($categories), $branch)) . '
            ) r
            JOIN articles a ON a.id = r.article_id
            ' . self::IMAGE_JOINS . '
            ORDER BY r.category_id, r.published_at DESC, r.article_id DESC',
            $params,
        );

        $cardsByCategory = [];
        foreach ($rows as $row) {
            $cardsByCategory[(int)$row['category_id']][] = $this->articleFactory->createCard($row);
        }

        $result = [];
        foreach ($categories as $category) {
            if (!isset($cardsByCategory[$category->id])) {
                continue;
            }

            $result[] = new CategoryLatestArticles($category, $cardsByCategory[$category->id]);
        }

        return $result;
    }
}
