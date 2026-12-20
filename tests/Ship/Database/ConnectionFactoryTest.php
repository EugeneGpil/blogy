<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Database\ConnectionFactory;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class ConnectionFactoryTest extends DatabaseTestCase
{
    /** @var array<string, string|false> */
    private array $originalEnv = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (ConnectionFactory::REQUIRED_VARIABLES as $name) {
            $this->originalEnv[$name] = getenv($name);
        }
        putenv('DB_DATABASE=' . $this->databaseName());
        putenv('DB_HOST=' . ($this->originalEnv['DB_HOST'] ?: '127.0.0.1'));
        putenv('DB_PORT=' . ($this->originalEnv['DB_PORT'] ?: '3306'));
    }

    protected function tearDown(): void
    {
        foreach ($this->originalEnv as $name => $value) {
            putenv($value === false ? $name : "$name=$value");
        }
        parent::tearDown();
    }

    #[Test]
    public function it_connects_to_the_database_named_in_the_environment(): void
    {
        $pdo = $this->create();

        $this->assertInstanceOf(PDO::class, $pdo);
        $this->assertSame($this->databaseName(), $this->fetchValue('SELECT DATABASE()', connection: $pdo));
    }

    #[Test]
    public function it_throws_exceptions_on_sql_errors(): void
    {
        $pdo = $this->create();

        $this->assertSame(PDO::ERRMODE_EXCEPTION, $pdo->getAttribute(PDO::ATTR_ERRMODE));
        $this->expectException(PDOException::class);
        $pdo->query('SELECT * FROM no_such_table');
    }

    #[Test]
    public function it_fetches_associative_rows_by_default(): void
    {
        $pdo = $this->create();

        $this->assertSame(PDO::FETCH_ASSOC, $pdo->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE));
        $this->assertSame(['one' => 1], $this->fetchExistingRow('SELECT 1 AS one', connection: $pdo));
    }

    #[Test]
    public function it_uses_native_prepared_statements(): void
    {
        $pdo = $this->create();

        $this->assertFalse((bool)$pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES));
    }

    #[Test]
    public function it_talks_utf8mb4(): void
    {
        $pdo = $this->create();

        $this->assertSame('utf8mb4', $this->fetchValue('SELECT @@character_set_client', connection: $pdo));
        $this->assertSame('utf8mb4', $this->fetchValue('SELECT @@character_set_connection', connection: $pdo));
        $this->assertSame("\u{1F680}", $this->fetchValue('SELECT CONVERT(_utf8mb4 0xF09F9A80 USING utf8mb4)', connection: $pdo));
    }

    #[Test]
    #[DataProvider('requiredVariables')]
    public function it_names_the_variable_when_it_is_unset(string $variable): void
    {
        putenv($variable);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("missing environment variable $variable");
        $this->create();
    }

    #[Test]
    #[DataProvider('requiredVariables')]
    public function it_names_the_variable_when_it_is_empty(string $variable): void
    {
        putenv("$variable=");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("missing environment variable $variable");
        $this->create();
    }

    #[Test]
    public function it_throws_a_pdo_exception_when_the_server_is_down(): void
    {
        putenv('DB_PORT=1');

        $this->expectException(PDOException::class);
        $this->create();
    }

    #[Test]
    public function it_throws_a_pdo_exception_on_wrong_credentials(): void
    {
        putenv('DB_PASSWORD=definitely-wrong-password');

        $this->expectException(PDOException::class);
        $this->create();
    }

    private function create(): PDO
    {
        return $this->container()->get(ConnectionFactory::class)->createFromEnvironment();
    }
}
