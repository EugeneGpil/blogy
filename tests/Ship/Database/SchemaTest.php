<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class SchemaTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function tables(): array
    {
        return [
            'categories' => ['categories'],
            'articles' => ['articles'],
            'article_category' => ['article_category'],
            'images' => ['images'],
            'scheduled_commands' => ['scheduled_commands'],
        ];
    }

    #[Test]
    #[DataProvider('tables')]
    public function it_uses_innodb_and_utf8mb4_collation_on_every_table(string $table): void
    {
        $row = $this->fetchExistingRow(
            'SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$this->databaseName(), $table],
        );

        $this->assertSame('InnoDB', $row['ENGINE']);
        $this->assertSame('utf8mb4_0900_ai_ci', $row['TABLE_COLLATION']);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function columns(): array
    {
        return [
            'categories.id' => ['categories', 'id', 'int unsigned', 'NO'],
            'categories.name' => ['categories', 'name', 'varchar(100)', 'NO'],
            'categories.slug' => ['categories', 'slug', 'varchar(100)', 'NO'],
            'categories.description' => ['categories', 'description', 'varchar(500)', 'NO'],
            'articles.id' => ['articles', 'id', 'int unsigned', 'NO'],
            'articles.title' => ['articles', 'title', 'varchar(255)', 'NO'],
            'articles.announce' => ['articles', 'announce', 'varchar(500)', 'NO'],
            'articles.content' => ['articles', 'content', 'mediumtext', 'NO'],
            'articles.views' => ['articles', 'views', 'int unsigned', 'NO'],
            'articles.created_at' => ['articles', 'created_at', 'datetime', 'NO'],
            'articles.updated_at' => ['articles', 'updated_at', 'datetime', 'NO'],
            'article_category.article_id' => ['article_category', 'article_id', 'int unsigned', 'NO'],
            'article_category.category_id' => ['article_category', 'category_id', 'int unsigned', 'NO'],
            'article_category.published_at' => ['article_category', 'published_at', 'datetime', 'NO'],
            'article_category.views' => ['article_category', 'views', 'int unsigned', 'NO'],
            'images.id' => ['images', 'id', 'int unsigned', 'NO'],
            'images.model_type' => ['images', 'model_type', "enum('article','category')", 'NO'],
            'images.model_id' => ['images', 'model_id', 'int unsigned', 'NO'],
            'images.variant' => ['images', 'variant', "enum('mobile.fallback','mobile.modern','desktop.fallback','desktop.modern')", 'NO'],
            'images.path' => ['images', 'path', 'varchar(255)', 'NO'],
            'images.width' => ['images', 'width', 'smallint unsigned', 'NO'],
            'images.height' => ['images', 'height', 'smallint unsigned', 'NO'],
            'scheduled_commands.name' => ['scheduled_commands', 'name', 'varchar(64)', 'NO'],
            'scheduled_commands.last_run_at' => ['scheduled_commands', 'last_run_at', 'datetime', 'NO'],
        ];
    }

    #[Test]
    #[DataProvider('columns')]
    public function it_declares_the_column_type_and_not_null(string $table, string $column, string $type, string $nullable): void
    {
        $row = $this->findRow(
            'SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->databaseName(), $table, $column],
        );

        $this->assertNotNull($row, "$table.$column must exist");
        $this->assertSame($type, $row['COLUMN_TYPE']);
        $this->assertSame($nullable, $row['IS_NULLABLE']);
    }

    #[Test]
    public function it_has_a_slug_column_on_articles(): void
    {
        $names = array_column(
            $this->fetchRows('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$this->databaseName(), 'articles']),
            'COLUMN_NAME',
        );

        $this->assertContains('slug', $names);
        $this->assertNotContains('image', $names);
    }

    #[Test]
    public function it_auto_increments_the_id_of_every_table_that_has_one(): void
    {
        foreach (['categories', 'articles', 'images'] as $table) {
            $row = $this->fetchExistingRow(
                "SELECT EXTRA, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = 'id'",
                [$this->databaseName(), $table],
            );
            $this->assertStringContainsString('auto_increment', $row['EXTRA'], $table);
            $this->assertSame('PRI', $row['COLUMN_KEY'], $table);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: list<string>, 3: bool}>
     */
    public static function indexes(): array
    {
        return [
            'categories name unique' => ['categories', 'uq_categories_name', ['name'], true],
            'categories slug unique' => ['categories', 'uq_categories_slug', ['slug'], true],
            'article_category primary' => ['article_category', 'PRIMARY', ['article_id', 'category_id'], true],
            'article_category by category and date' => ['article_category', 'idx_article_category_category_published', ['category_id', 'published_at', 'article_id'], false],
            'article_category by category and views' => ['article_category', 'idx_article_category_category_views', ['category_id', 'views', 'article_id'], false],
            'scheduled_commands primary' => ['scheduled_commands', 'PRIMARY', ['name'], true],
            'images unique' => ['images', 'uq_images_model_variant', ['model_type', 'model_id', 'variant'], true],
        ];
    }

    /**
     * @param string $table
     * @param string $index
     * @param list<string> $columns
     * @param bool $isUnique
     * @return void
     */
    #[Test]
    #[DataProvider('indexes')]
    public function it_has_the_named_index_with_columns_in_order(string $table, string $index, array $columns, bool $isUnique): void
    {
        $rows = $this->fetchRows(
            'SELECT COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX',
            [$this->databaseName(), $table, $index],
        );

        $this->assertSame($columns, array_column($rows, 'COLUMN_NAME'), "$table.$index columns");
        $this->assertSame($isUnique ? '0' : '1', (string)$rows[0]['NON_UNIQUE'], "$table.$index uniqueness");
    }

    #[Test]
    public function it_sorts_the_published_and_views_indexes_descending(): void
    {
        $expected = [
            ['article_category', 'idx_article_category_category_published', ['A', 'D', 'D']],
            ['article_category', 'idx_article_category_category_views', ['A', 'D', 'D']],
        ];
        foreach ($expected as [$table, $index, $directions]) {
            $rows = $this->fetchRows(
                'SELECT COLLATION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? ORDER BY SEQ_IN_INDEX',
                [$this->databaseName(), $table, $index],
            );
            $this->assertSame($directions, array_column($rows, 'COLLATION'), $index);
        }
    }

    #[Test]
    public function it_has_no_published_at_column_or_index_on_articles(): void
    {
        $columns = array_column(
            $this->fetchRows('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$this->databaseName(), 'articles']),
            'COLUMN_NAME',
        );
        $indexes = array_column(
            $this->fetchRows('SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$this->databaseName(), 'articles']),
            'INDEX_NAME',
        );

        $this->assertNotContains('published_at', $columns);
        $this->assertEqualsCanonicalizing(['PRIMARY', 'uq_articles_slug'], $indexes);
    }

    #[Test]
    public function it_has_no_idx_articles_views_anywhere(): void
    {
        $rows = $this->fetchRows(
            "SELECT TABLE_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND INDEX_NAME = 'idx_articles_views'",
            [$this->databaseName()],
        );

        $this->assertSame([], $rows);
    }

    #[Test]
    public function it_defaults_the_link_views_to_zero(): void
    {
        $category = $this->insertCategory('PHP');
        $article = $this->insertArticle();
        $this->link($article, $category);

        $row = $this->fetchExistingRow('SELECT views FROM article_category WHERE article_id = ?', [$article]);

        $this->assertSame(0, (int)$row['views']);
    }

    #[Test]
    public function it_stores_variants_as_ascii_with_a_case_sensitive_collation(): void
    {
        $row = $this->fetchExistingRow(
            "SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'images' AND COLUMN_NAME = 'variant'",
            [$this->databaseName()],
        );

        $this->assertSame('ascii', $row['CHARACTER_SET_NAME']);
        $this->assertSame('ascii_bin', $row['COLLATION_NAME']);
    }

    #[Test]
    public function it_rejects_a_variant_differing_only_in_case(): void
    {
        $this->assertDatabaseRejects(fn() => $this->insertImage(1, 'MOBILE.FALLBACK'));
        $this->assertSame(0, $this->countRows('images'));
    }

    #[Test]
    public function it_declares_exactly_the_four_variants_in_order(): void
    {
        $row = $this->fetchExistingRow(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'images' AND COLUMN_NAME = 'variant'",
            [$this->databaseName()],
        );

        $this->assertSame(
            "enum('mobile.fallback','mobile.modern','desktop.fallback','desktop.modern')",
            $row['COLUMN_TYPE'],
        );
    }

    #[Test]
    public function it_stores_scheduled_job_names_as_ascii_bin(): void
    {
        $row = $this->fetchExistingRow(
            "SELECT CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'scheduled_commands' AND COLUMN_NAME = 'name'",
            [$this->databaseName()],
        );

        $this->assertSame('ascii', $row['CHARACTER_SET_NAME']);
        $this->assertSame('ascii_bin', $row['COLLATION_NAME']);
    }

    #[Test]
    public function it_rejects_a_duplicate_scheduled_job_name(): void
    {
        $insert = fn() => $this->pdo()->exec("INSERT INTO scheduled_commands (name, last_run_at) VALUES ('job', '2024-01-02 03:04:05')");
        $insert();

        $this->assertDatabaseRejects($insert);
    }

    #[Test]
    public function it_has_no_foreign_key_on_scheduled_commands(): void
    {
        $row = $this->fetchExistingRow(
            "SELECT COUNT(*) AS total FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'scheduled_commands' AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
            [$this->databaseName()],
        );

        $this->assertSame(0, (int)$row['total']);
    }

    #[Test]
    public function it_does_not_keep_the_old_category_only_index(): void
    {
        $rows = $this->fetchRows(
            "SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'article_category' AND INDEX_NAME = 'idx_article_category_category'",
            [$this->databaseName()],
        );

        $this->assertSame([], $rows);
    }

    #[Test]
    public function it_requires_published_at_on_a_link_row(): void
    {
        $category = $this->insertCategory('PHP');
        $article = $this->insertArticle();

        $this->assertDatabaseRejects(fn() => $this->pdo()
            ->prepare('INSERT INTO article_category (article_id, category_id) VALUES (?, ?)')
            ->execute([$article, $category]));
    }

    #[Test]
    public function it_rejects_an_unknown_image_model_type(): void
    {
        $this->assertDatabaseRejects(fn() => $this->insertImage(1, 'mobile.fallback', 'comment'));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function foreignKeys(): array
    {
        return [
            'article' => ['fk_article_category_article', 'article_id', 'articles'],
            'category' => ['fk_article_category_category', 'category_id', 'categories'],
        ];
    }

    #[Test]
    #[DataProvider('foreignKeys')]
    public function it_cascades_deletes_through_each_article_category_foreign_key(string $name, string $column, string $parent): void
    {
        $rule = $this->findRow(
            'SELECT DELETE_RULE, REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = ? AND CONSTRAINT_NAME = ?',
            [$this->databaseName(), $name],
        );
        $usage = $this->fetchExistingRow(
            'SELECT COLUMN_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ? AND CONSTRAINT_NAME = ?',
            [$this->databaseName(), $name],
        );

        $this->assertNotNull($rule, "$name must exist");
        $this->assertSame('CASCADE', $rule['DELETE_RULE']);
        $this->assertSame($parent, $rule['REFERENCED_TABLE_NAME']);
        $this->assertSame($column, $usage['COLUMN_NAME']);
        $this->assertSame('id', $usage['REFERENCED_COLUMN_NAME']);
    }

    #[Test]
    public function it_has_no_foreign_key_on_images(): void
    {
        $row = $this->fetchExistingRow(
            "SELECT COUNT(*) AS total FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'images' AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
            [$this->databaseName()],
        );

        $this->assertSame(0, (int)$row['total']);
    }

    #[Test]
    public function it_removes_only_link_rows_when_a_category_is_deleted(): void
    {
        $keptCategoryId = $this->insertCategory('Keep');
        $deletedCategoryId = $this->insertCategory('Drop');
        $article = $this->insertArticle();
        $this->link($article, $keptCategoryId);
        $this->link($article, $deletedCategoryId);

        $this->pdo()->exec("DELETE FROM categories WHERE id = $deletedCategoryId");

        $this->assertSame(1, $this->countRows('article_category'));
        $this->assertSame(1, $this->countRows('articles'));
        $this->assertSame(1, $this->countRows('categories'));
    }

    #[Test]
    public function it_removes_only_link_rows_when_an_article_is_deleted(): void
    {
        $category = $this->insertCategory('Keep');
        $deletedArticleId = $this->insertArticle('Drop');
        $keptArticleId = $this->insertArticle('Keep');
        $this->link($deletedArticleId, $category);
        $this->link($keptArticleId, $category);

        $this->pdo()->exec("DELETE FROM articles WHERE id = $deletedArticleId");

        $this->assertSame(1, $this->countRows('article_category'));
        $this->assertSame(1, $this->countRows('categories'));
        $this->assertSame(1, $this->countRows('articles'));
    }

    #[Test]
    public function it_does_not_delete_images_when_their_article_is_deleted(): void
    {
        $article = $this->insertArticle();
        $this->insertImage($article, 'mobile.fallback');

        $this->pdo()->exec("DELETE FROM articles WHERE id = $article");

        $this->assertSame(1, $this->countRows('images'));
    }

    #[Test]
    public function it_rejects_a_link_to_a_missing_article(): void
    {
        $category = $this->insertCategory('PHP');

        $this->assertDatabaseRejects(fn() => $this->link(999999, $category));
    }

    #[Test]
    public function it_rejects_a_link_to_a_missing_category(): void
    {
        $article = $this->insertArticle();

        $this->assertDatabaseRejects(fn() => $this->link($article, 999999));
    }

    #[Test]
    public function it_rejects_a_duplicate_article_category_pair(): void
    {
        $category = $this->insertCategory('PHP');
        $article = $this->insertArticle();
        $this->link($article, $category);

        $this->assertDatabaseRejects(fn() => $this->link($article, $category));
    }

    #[Test]
    public function it_rejects_a_duplicate_category_name(): void
    {
        $this->insertCategory('PHP', 'php');

        $this->assertDatabaseRejects(fn() => $this->insertCategory('PHP', 'php-two'));
    }

    #[Test]
    public function it_rejects_a_duplicate_category_slug(): void
    {
        $this->insertCategory('PHP', 'php');

        $this->assertDatabaseRejects(fn() => $this->insertCategory('PHP Two', 'php'));
    }

    #[Test]
    public function it_rejects_a_duplicate_article_slug(): void
    {
        $statement = $this->pdo()->prepare('INSERT INTO articles (title, slug, announce, content) VALUES (?, ?, ?, ?)');
        $statement->execute(['One', 'same', 'a', 'c']);

        $this->assertDatabaseRejects(static fn() => $statement->execute(['Two', 'same', 'a', 'c']));
    }

    #[Test]
    public function it_rejects_an_article_without_a_slug(): void
    {
        $statement = $this->pdo()->prepare('INSERT INTO articles (title, announce, content) VALUES (?, ?, ?)');

        $this->assertDatabaseRejects(static fn() => $statement->execute(['One', 'a', 'c']));
    }

    #[Test]
    public function it_rejects_a_duplicate_image_for_the_same_model_and_variant(): void
    {
        $this->insertImage(1, 'mobile.fallback');

        $this->assertDatabaseRejects(fn() => $this->insertImage(1, 'mobile.fallback'));
    }

    #[Test]
    public function it_stores_four_images_per_article_one_for_each_variant(): void
    {
        foreach (['mobile.fallback', 'mobile.modern', 'desktop.fallback', 'desktop.modern'] as $variant) {
            $this->insertImage(1, $variant);
        }

        $this->assertSame(4, $this->countRows('images'));
    }

    #[Test]
    public function it_allows_the_same_variant_for_another_model_id_or_model_type(): void
    {
        $this->insertImage(1, 'mobile.fallback');
        $this->insertImage(2, 'mobile.fallback');
        $this->insertImage(1, 'mobile.fallback', 'category');

        $this->assertSame(3, $this->countRows('images'));
    }

    #[Test]
    public function it_has_no_format_column_on_images(): void
    {
        $names = array_column(
            $this->fetchRows('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$this->databaseName(), 'images']),
            'COLUMN_NAME',
        );

        $this->assertNotContains('format', $names);
    }

    #[Test]
    #[DataProvider('unknownVariants')]
    public function it_rejects_a_variant_outside_the_four_known_ones(string $variant): void
    {
        $this->assertDatabaseRejects(fn() => $this->insertImage(1, $variant));
        $this->assertSame(0, $this->countRows('images'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unknownVariants(): array
    {
        return [
            'unknown name' => ['tablet.modern'],
            'empty string' => [''],
            'bogus' => ['bogus'],
        ];
    }

    #[Test]
    public function it_round_trips_emoji_in_title_and_content(): void
    {
        $title = "Rocket \u{1F680} and \u{1F600} caf\u{E9}";
        $statement = $this->pdo()->prepare(
            'INSERT INTO articles (title, slug, announce, content) VALUES (?, ?, ?, ?)',
        );
        $statement->execute([$title, 'emoji', "\u{1F4A1}", "\u{1F680} body"]);

        $row = $this->fetchExistingRow('SELECT title, announce, content FROM articles', []);

        $this->assertSame($title, $row['title']);
        $this->assertSame("\u{1F4A1}", $row['announce']);
        $this->assertSame("\u{1F680} body", $row['content']);
    }

    #[Test]
    public function it_defaults_views_to_zero(): void
    {
        $id = $this->insertArticle();

        $row = $this->fetchExistingRow('SELECT views FROM articles WHERE id = ?', [$id]);

        $this->assertSame(0, (int)$row['views']);
    }

    #[Test]
    public function it_increments_views_atomically_with_the_counter_update(): void
    {
        $id = $this->insertArticle();

        $this->pdo()->exec("UPDATE articles SET views = views + 1 WHERE id = $id");
        $this->pdo()->exec("UPDATE articles SET views = views + 1 WHERE id = $id");

        $this->assertSame(2, (int)$this->fetchExistingRow('SELECT views FROM articles WHERE id = ?', [$id])['views']);
    }

    #[Test]
    public function it_fills_created_at_and_updated_at_on_insert(): void
    {
        $id = $this->insertArticle();

        $row = $this->fetchExistingRow('SELECT created_at, updated_at FROM articles WHERE id = ?', [$id]);

        $this->assertNotNull($row['created_at']);
        $this->assertNotNull($row['updated_at']);
    }

    #[Test]
    public function it_moves_updated_at_forward_on_update_and_keeps_created_at(): void
    {
        $id = $this->insertArticle();
        $this->pdo()->exec("UPDATE articles SET created_at = '2020-01-01 00:00:00', updated_at = '2020-01-01 00:00:00' WHERE id = $id");

        $this->pdo()->exec("UPDATE articles SET title = 'Changed' WHERE id = $id");

        $row = $this->fetchExistingRow('SELECT created_at, updated_at FROM articles WHERE id = ?', [$id]);
        $this->assertSame('2020-01-01 00:00:00', $row['created_at']);
        $this->assertGreaterThan('2020-01-01 00:00:00', $row['updated_at']);
    }

    #[Test]
    public function it_stores_a_large_article_body(): void
    {
        $body = str_repeat('x', 200000);
        $statement = $this->pdo()->prepare(
            'INSERT INTO articles (title, slug, announce, content) VALUES (?, ?, ?, ?)',
        );
        $statement->execute(['Big', 'big', 'Announce', $body]);

        $this->assertSame(200000, (int)$this->fetchExistingRow('SELECT LENGTH(content) AS size FROM articles')['size']);
    }

    #[Test]
    public function it_rejects_a_title_longer_than_255_characters_in_strict_mode(): void
    {
        $statement = $this->pdo()->prepare(
            'INSERT INTO articles (title, slug, announce, content) VALUES (?, ?, ?, ?)',
        );

        $this->assertDatabaseRejects(static fn() => $statement->execute([str_repeat('a', 256), 'a', 'A', 'C']));
    }

    private function link(int $articleId, int $categoryId): void
    {
        $this->pdo()->prepare('INSERT INTO article_category (article_id, category_id, published_at) VALUES (?, ?, ?)')
            ->execute([$articleId, $categoryId, '2024-01-02 03:04:05']);
    }

    private function insertImage(int $modelId, string $variant, string $modelType = 'article'): void
    {
        $this->pdo()->prepare(
            'INSERT INTO images (model_type, model_id, variant, path, width, height) VALUES (?, ?, ?, ?, 640, 400)',
        )->execute([$modelType, $modelId, $variant, "uploads/$modelId-$variant.img"]);
    }

    private function assertDatabaseRejects(callable $action): void
    {
        try {
            $action();
        } catch (PDOException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('The database must reject this statement');
    }
}
