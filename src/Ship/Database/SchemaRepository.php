<?php

declare(strict_types=1);

namespace App\Ship\Database;

use InvalidArgumentException;
use PDO;

final class SchemaRepository
{
    public const LOCK_NAME = 'blogy_migrate';
    private const TABLE_TYPE_BASE = 'BASE TABLE';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function execute(string $statement): void
    {
        $this->pdo->exec($statement);
    }

    /**
     * @return list<string>
     */
    public function findTableNames(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ? ORDER BY TABLE_NAME',
        );
        $statement->execute([self::TABLE_TYPE_BASE]);

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param list<string> $tables
     */
    public function dropTables(array $tables): void
    {
        foreach ($tables as $table) {
            // Matches a plain identifier: "images" -> ok, "images; DROP" -> rejected
            if (preg_match('/^[A-Za-z0-9_]+\z/', $table) !== 1) {
                throw new InvalidArgumentException("invalid table name $table");
            }
        }

        // Foreign key checks are off only for the drops, so the table order does not matter; finally restores them even on failure.
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $this->pdo->exec("DROP TABLE IF EXISTS `$table`");
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public function ensureMigrationsTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                name VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                batch INT UNSIGNED NOT NULL,
                applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (name),
                KEY idx_migrations_batch (batch)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci',
        );
    }

    /**
     * @return list<string>
     */
    public function findAppliedNames(): array
    {
        $statement = $this->pdo->prepare('SELECT name FROM migrations ORDER BY name');
        $statement->execute();

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return list<string>
     */
    public function findLastBatchNames(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT name FROM migrations WHERE batch = (SELECT MAX(batch) FROM migrations) ORDER BY name DESC',
        );
        $statement->execute();

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function nextBatchNumber(): int
    {
        $statement = $this->pdo->prepare('SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations');
        $statement->execute();

        return (int)$statement->fetchColumn();
    }

    public function recordApplied(string $name, int $batch): void
    {
        $statement = $this->pdo->prepare('INSERT INTO migrations (name, batch) VALUES (?, ?)');
        $statement->execute([$name, $batch]);
    }

    public function deleteApplied(string $name): void
    {
        $statement = $this->pdo->prepare('DELETE FROM migrations WHERE name = ?');
        $statement->execute([$name]);
    }

    public function tryAcquireLock(int $timeoutSeconds): bool
    {
        $statement = $this->pdo->prepare('SELECT GET_LOCK(?, ?)');
        $statement->execute([self::LOCK_NAME, $timeoutSeconds]);

        return (int)$statement->fetchColumn() === 1;
    }

    public function releaseLock(): void
    {
        $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
        $statement->execute([self::LOCK_NAME]);
    }
}
