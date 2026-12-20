<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Console\CommandResult;
use App\Ship\Console\CommandRunner;
use App\Ship\Console\Input;
use App\Ship\Container;
use App\Ship\Database\ApplyMigrationsTask;
use App\Ship\Database\ConnectionFactory;
use App\Ship\Database\MigrationDirectory;
use App\Ship\Database\MigrationFile;
use App\Ship\Database\MigrationLockTask;
use App\Ship\Database\SchemaRepository;
use PDO;
use Pdo\Mysql;
use PDOException;
use PDOStatement;
use RuntimeException;
use Tests\ServiceTestCase;

abstract class DatabaseTestCase extends ServiceTestCase
{
    protected const TABLES = ['categories', 'articles', 'article_category', 'images', 'scheduled_commands'];

    private ?PDO $serverPdo = null;
    private ?PDO $pdo = null;
    private string $databaseName = '';
    private int $articleSlugCounter = 0;
    /** @var list<string> */
    private array $temporaryDirectories = [];

    protected function setUp(): void
    {
        $this->databaseName = 'blogy_test_' . getmypid() . '_' . bin2hex(random_bytes(3));

        try {
            $this->serverPdo = $this->connect(null);
            $this->serverPdo->exec("CREATE DATABASE `$this->databaseName` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        } catch (PDOException $e) {
            $this->serverPdo = null;
            $this->fail('Cannot create a throwaway database as the app user: run "make db-grant" once (' . $e->getMessage() . ')');
        }

        $this->pdo = $this->connect($this->databaseName);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryDirectories as $directory) {
            array_map('unlink', glob("$directory/*") ?: []);
            rmdir($directory);
        }
        $this->temporaryDirectories = [];
        $this->pdo = null;
        $this->serverPdo?->exec("DROP DATABASE IF EXISTS `$this->databaseName`");
        $this->serverPdo = null;
        // containers form reference cycles that keep their PDO open past the test and exhaust max_connections
        gc_collect_cycles();
    }

    protected function pdo(): PDO
    {
        return $this->pdo ?? throw new RuntimeException('The test database is not connected');
    }

    protected function serverPdo(): PDO
    {
        return $this->serverPdo ?? throw new RuntimeException('The server connection is not open');
    }

    /**
     * @param string $sql
     * @param list<mixed> $params
     * @param ?PDO $connection
     * @return PDOStatement
     */
    protected function runQuery(string $sql, array $params = [], ?PDO $connection = null): PDOStatement
    {
        $statement = ($connection ?? $this->pdo())->prepare($sql);
        if ($statement === false) {
            $this->fail("The database refused to prepare: $sql");
        }
        $statement->execute($params);

        return $statement;
    }

    /**
     * @param string $sql
     * @param list<mixed> $params
     * @param ?PDO $connection
     * @return mixed
     */
    protected function fetchValue(string $sql, array $params = [], ?PDO $connection = null): mixed
    {
        return $this->runQuery($sql, $params, $connection)->fetchColumn();
    }

    /**
     * @param string $sql
     * @param list<mixed> $params
     * @param ?PDO $connection
     * @return array<string, mixed>|null
     */
    protected function findRow(string $sql, array $params = [], ?PDO $connection = null): ?array
    {
        $row = $this->runQuery($sql, $params, $connection)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param string $sql
     * @param list<mixed> $params
     * @param ?PDO $connection
     * @return array<string, mixed>
     */
    protected function fetchExistingRow(string $sql, array $params = [], ?PDO $connection = null): array
    {
        return $this->findRow($sql, $params, $connection) ?? $this->fail("The query returned no row: $sql");
    }

    /**
     * @param string $sql
     * @param list<mixed> $params
     * @param ?PDO $connection
     * @return list<array<string, mixed>>
     */
    protected function fetchRows(string $sql, array $params = [], ?PDO $connection = null): array
    {
        return array_values($this->runQuery($sql, $params, $connection)->fetchAll());
    }

    protected function newConnection(): PDO
    {
        return $this->connect($this->databaseName);
    }

    protected function databaseName(): string
    {
        return $this->databaseName;
    }

    /**
     * @return list<MigrationFile>
     */
    protected function migrationFiles(): array
    {
        return $this->container()->get(MigrationDirectory::class)->loadAll();
    }

    protected function migrationFile(string $name, string $upSql, string $downSql = 'DROP TABLE IF EXISTS never_created'): MigrationFile
    {
        return new MigrationFile($name, $upSql, $downSql);
    }

    protected function container(): Container
    {
        return $this->newContainerOn($this->pdo());
    }

    /**
     * @param list<MigrationFile> $files
     */
    protected function containerWithMigrations(array $files): Container
    {
        $path = sys_get_temp_dir() . '/blogy_migrations_' . getmypid() . '_' . bin2hex(random_bytes(3));
        mkdir($path);
        $this->temporaryDirectories[] = $path;
        foreach ($files as $file) {
            file_put_contents("$path/$file->name", $file->upSql);
            file_put_contents("$path/" . substr($file->name, 0, -4) . '.down.sql', $file->downSql);
        }

        $container = $this->newContainerOn($this->pdo());
        $this->bindMigrationsDirectory($container, $path);

        return $container;
    }

    /**
     * @param string $name
     * @param list<string> $arguments
     * @param Container|null $container
     * @return CommandResult
     */
    protected function runCommand(string $name, array $arguments = [], ?Container $container = null): CommandResult
    {
        $runner = ($container ?? $this->container())->get(CommandRunner::class);

        return $runner->run(new Input($name, $arguments));
    }

    protected function containerOnNewConnection(): Container
    {
        return $this->newContainerOn($this->newConnection());
    }

    protected function migrationLockTask(): MigrationLockTask
    {
        return $this->container()->get(MigrationLockTask::class);
    }

    private function newContainerOn(PDO $connection): Container
    {
        $container = $this->bindInNewContainer(PDO::class, static fn(): PDO => $connection);
        $container->bind(
            MigrationLockTask::class,
            static fn(Container $container): MigrationLockTask => new MigrationLockTask($container->get(SchemaRepository::class), 1),
        );

        return $container;
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function requiredVariables(): array
    {
        $cases = [];
        foreach (ConnectionFactory::REQUIRED_VARIABLES as $name) {
            $cases[strtolower(substr($name, 3))] = [$name];
        }

        return $cases;
    }

    protected function schemaRepository(): SchemaRepository
    {
        return $this->container()->get(SchemaRepository::class);
    }

    /**
     * @param list<MigrationFile>|null $files the real migrations folder when null
     * @return list<string>
     */
    protected function applyMigrations(?array $files = null): array
    {
        return $this->container()->get(ApplyMigrationsTask::class)->run($files ?? $this->migrationFiles());
    }

    protected function hasTable(string $table): bool
    {
        return (int)$this->fetchValue('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) === 1;
    }

    /**
     * @return list<string>
     */
    protected function tableNames(): array
    {
        $rows = $this->fetchRows('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME');

        return array_column($rows, 'TABLE_NAME');
    }

    /**
     * @return array<string, int> migration name => batch
     */
    protected function appliedBatches(): array
    {
        $rows = $this->fetchRows('SELECT name, batch FROM migrations ORDER BY name');

        return array_map('intval', array_column($rows, 'batch', 'name'));
    }

    protected function holdMigrationLockElsewhere(): PDO
    {
        $other = $this->newConnection();
        $statement = $other->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([SchemaRepository::LOCK_NAME]);
        $this->assertSame(1, (int)$statement->fetchColumn(), 'test must be able to hold the lock');

        return $other;
    }

    protected function assertMigrationLockHeldBy(PDO $holder): void
    {
        $statement = $holder->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
        $statement->execute([SchemaRepository::LOCK_NAME]);

        $this->assertSame(1, (int)$statement->fetchColumn(), 'the holder must still own the migration lock');
    }

    protected function isMigrationLockFree(): bool
    {
        $other = $this->newConnection();
        $statement = $other->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([SchemaRepository::LOCK_NAME]);

        return (int)$statement->fetchColumn() === 1;
    }

    protected function migrateOk(string $commandName = 'migrate'): void
    {
        $result = $this->runCommand($commandName);
        $this->assertSame(0, $result->exitCode(), "$commandName failed: " . implode("\n", $result->errorLines));
    }

    protected function insertCategory(string $name, ?string $slug = null): int
    {
        $statement = $this->pdo()->prepare('INSERT INTO categories (name, slug, description) VALUES (?, ?, ?)');
        $statement->execute([$name, $slug ?? strtolower($name), "About $name"]);

        return (int)$this->pdo()->lastInsertId();
    }

    protected function insertArticle(string $title = 'Title'): int
    {
        $statement = $this->pdo()->prepare(
            'INSERT INTO articles (title, slug, announce, content) VALUES (?, ?, ?, ?)',
        );
        $statement->execute([$title, $this->nextArticleSlug(), 'Announce', 'Content']);

        return (int)$this->pdo()->lastInsertId();
    }

    protected function insertArticleWith(string $title, string $announce, string $content, int $views): int
    {
        $this->runQuery(
            'INSERT INTO articles (title, slug, announce, content, views) VALUES (?, ?, ?, ?, ?)',
            [$title, $this->nextArticleSlug(), $announce, $content, $views],
        );

        return (int)$this->pdo()->lastInsertId();
    }

    protected function readArticleSlug(int $id): string
    {
        return (string)$this->fetchValue('SELECT slug FROM articles WHERE id = ?', [$id]);
    }

    protected function nextArticleSlug(): string
    {
        $this->articleSlugCounter++;

        return "article-$this->articleSlugCounter";
    }

    protected function linkArticle(int $articleId, int $categoryId, string $publishedAt, int $views = 0): void
    {
        $this->runQuery(
            'INSERT INTO article_category (article_id, category_id, published_at, views) VALUES (?, ?, ?, ?)',
            [$articleId, $categoryId, $publishedAt, $views],
        );
    }

    protected function insertArticleImage(int $articleId, string $variant, string $path, int $width, int $height): void
    {
        $this->runQuery(
            "INSERT INTO images (model_type, model_id, variant, path, width, height) VALUES ('article', ?, ?, ?, ?, ?)",
            [$articleId, $variant, $path, $width, $height],
        );
    }

    protected function countRows(string $table): int
    {
        return (int)$this->fetchValue("SELECT COUNT(*) FROM `$table`");
    }

    private function connect(?string $database): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;%scharset=utf8mb4',
            $this->readEnv('DB_HOST') ?? '127.0.0.1',
            $this->readEnv('DB_PORT') ?? '3306',
            $database === null ? '' : "dbname=$database;",
        );

        return new PDO($dsn, $this->readEnv('DB_USERNAME') ?? '', $this->readEnv('DB_PASSWORD') ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            Mysql::ATTR_INIT_COMMAND => "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'",
        ]);
    }

    protected function readEnv(string $name): ?string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? null : $value;
    }

    /**
     * @return array<string, string>
     */
    protected function inheritedEnv(): array
    {
        return array_map('strval', getenv());
    }
}
