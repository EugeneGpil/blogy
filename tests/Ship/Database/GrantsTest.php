<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use PDOException;
use PHPUnit\Framework\Attributes\Test;

final class GrantsTest extends DatabaseTestCase
{
    #[Test]
    public function it_lets_the_app_user_create_and_drop_a_blogy_test_database(): void
    {
        $name = 'blogy_test_grantcheck_' . bin2hex(random_bytes(3));

        $this->serverPdo()->exec("CREATE DATABASE `$name`");
        $this->serverPdo()->exec("DROP DATABASE `$name`");

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function it_denies_the_app_user_a_database_outside_the_blogy_test_prefix(): void
    {
        $name = 'other_db_' . bin2hex(random_bytes(3));

        try {
            $this->serverPdo()->exec("CREATE DATABASE `$name`");
        } catch (PDOException $e) {
            $this->assertStringContainsStringIgnoringCase('denied', $e->getMessage());

            return;
        }
        $this->serverPdo()->exec("DROP DATABASE `$name`");
        $this->fail('The app user must not be able to create a database outside blogy_test%');
    }
}
