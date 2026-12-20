<?php

declare(strict_types=1);

namespace Tests\Ship;

use App\Ship\Paths;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class PathsTest extends ServiceTestCase
{
    #[Test]
    public function it_joins_a_relative_path_to_the_root(): void
    {
        $paths = new Paths('/app', 'database/migrations');

        $this->assertSame('/app/config/paths.php', $paths->resolvePath('config/paths.php'));
    }

    #[Test]
    public function it_resolves_the_migrations_folder_against_the_root(): void
    {
        $paths = new Paths('/app', 'database/migrations');

        $this->assertSame('/app/database/migrations', $paths->getMigrationsDirectory());
    }

    #[Test]
    public function it_returns_the_root_it_was_given(): void
    {
        $this->assertSame('/app', (new Paths('/app', 'database/migrations'))->getRoot());
    }

    #[Test]
    public function it_resolves_the_real_migrations_folder_to_an_existing_directory(): void
    {
        $this->assertDirectoryExists($this->getService(Paths::class)->getMigrationsDirectory());
    }
}
