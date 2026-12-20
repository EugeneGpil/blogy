<?php

declare(strict_types=1);

namespace App\Ship\Database;

use PDO;
use RuntimeException;

final class ConnectionFactory
{
    public const REQUIRED_VARIABLES = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];

    public function createFromEnvironment(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $this->readEnvironment('DB_HOST'),
            $this->readEnvironment('DB_PORT'),
            $this->readEnvironment('DB_DATABASE'),
        );

        return new PDO($dsn, $this->readEnvironment('DB_USERNAME'), $this->readEnvironment('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    private function readEnvironment(string $name): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            throw new RuntimeException("missing environment variable $name");
        }

        return $value;
    }
}
