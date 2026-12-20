<?php

declare(strict_types=1);

namespace Tests\Config;

use App\Ship\Container;
use App\Ship\Database\MigrationDirectory;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class BootstrapTest extends ServiceTestCase
{
    #[Test]
    public function it_returns_the_container(): void
    {
        $this->assertInstanceOf(Container::class, $this->loadBootstrap());
    }

    #[Test]
    public function it_returns_a_new_container_on_every_require(): void
    {
        $first = $this->loadBootstrap();
        $second = $this->loadBootstrap();

        $this->assertNotSame($first, $second);
    }

    #[Test]
    public function it_prints_nothing_when_required(): void
    {
        ob_start();
        $this->loadBootstrap();
        $output = (string)ob_get_clean();

        $this->assertSame('', $output);
    }

    #[Test]
    public function it_gives_a_container_that_resolves_the_migration_directory_without_a_database(): void
    {
        $directory = $this->loadBootstrap()->get(MigrationDirectory::class);

        $this->assertInstanceOf(MigrationDirectory::class, $directory);
    }

    private function loadBootstrap(): Container
    {
        return require $this->getPaths()->resolvePath('bin/bootstrap.php');
    }
}
