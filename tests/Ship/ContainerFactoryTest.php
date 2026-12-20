<?php

declare(strict_types=1);

namespace Tests\Ship;

use App\Ship\Console\CommandRunner;
use App\Ship\Console\Schedule;
use App\Ship\Container;
use App\Ship\ContainerFactory;
use App\Ship\Database\MigrationDirectory;
use App\Ship\Paths;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class ContainerFactoryTest extends ServiceTestCase
{
    /** @var list<string> */
    private array $temporaryRoots = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryRoots as $root) {
            foreach (['paths', 'commands', 'schedule'] as $name) {
                if (is_file("$root/config/$name.php")) {
                    unlink("$root/config/$name.php");
                }
            }
            rmdir("$root/config");
            rmdir($root);
        }
        parent::tearDown();
    }

    #[Test]
    public function it_returns_a_new_container_on_every_create(): void
    {
        $first = $this->loadContainer();
        $second = $this->loadContainer();

        $this->assertInstanceOf(Container::class, $first);
        $this->assertNotSame($first, $second);
    }

    #[Test]
    public function it_binds_paths_with_the_root_it_was_given(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[]');

        $paths = (new ContainerFactory($root))->create()->get(Paths::class);

        $this->assertSame($root, $paths->getRoot());
        $this->assertSame("$root/migrations", $paths->getMigrationsDirectory());
    }

    #[Test]
    public function it_refuses_a_paths_config_without_the_migrations_key(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[]', paths: '[]');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/must define "migrations"/');
        (new ContainerFactory($root))->create();
    }

    #[Test]
    public function it_refuses_a_scheduled_command_that_is_not_registered(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[SyncCategoryViewsCommand::class => 10]');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/SyncCategoryViewsCommand is not registered/');
        (new ContainerFactory($root))->create()->get(Schedule::class);
    }

    #[Test]
    public function it_resolves_the_migration_directory_without_a_database_connection(): void
    {
        $directory = $this->loadContainer()->get(MigrationDirectory::class);

        $this->assertInstanceOf(MigrationDirectory::class, $directory);
    }

    #[Test]
    public function it_points_the_migration_directory_at_the_real_migrations_folder(): void
    {
        $files = $this->loadContainer()->get(MigrationDirectory::class)->loadAll();

        $this->assertSame('0001_create_tables.sql', $files[0]->name);
    }

    #[Test]
    public function it_schedules_the_category_views_sync_every_ten_minutes(): void
    {
        $schedule = $this->loadContainer()->get(Schedule::class);

        $this->assertCount(1, $schedule->commands);
        $this->assertSame('category-views:sync', $schedule->commands[0]->commandName);
        $this->assertSame(10, $schedule->commands[0]->everyMinutes);
    }

    #[Test]
    public function it_builds_a_command_runner(): void
    {
        $this->assertInstanceOf(CommandRunner::class, $this->loadContainer()->get(CommandRunner::class));
    }

    private function temporaryRoot(string $commands, string $schedule, string $paths = "['migrations' => 'migrations']"): string
    {
        $root = sys_get_temp_dir() . '/blogy_root_' . getmypid() . '_' . bin2hex(random_bytes(3));
        mkdir("$root/config", 0777, true);
        $this->temporaryRoots[] = $root;
        $header = "<?php\ndeclare(strict_types=1);\nuse App\\Command\\SyncCategoryViewsCommand;\n";
        file_put_contents("$root/config/paths.php", "<?php\nreturn $paths;\n");
        file_put_contents("$root/config/commands.php", "{$header}return $commands;\n");
        file_put_contents("$root/config/schedule.php", "{$header}return $schedule;\n");

        return $root;
    }

    private function loadContainer(): Container
    {
        return (new ContainerFactory($this->getPaths()->getRoot()))->create();
    }
}
