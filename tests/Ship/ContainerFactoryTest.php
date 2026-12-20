<?php

declare(strict_types=1);

namespace Tests\Ship;

use App\Ship\Console\CommandRunner;
use App\Ship\Console\Schedule;
use App\Ship\Container;
use App\Ship\ContainerFactory;
use App\Ship\Database\MigrationDirectory;
use App\Ship\Database\NullQueryLog;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use App\Ship\Debug;
use App\Ship\Http\ErrorPages;
use App\Ship\Http\Router;
use App\Ship\Paths;
use App\Ship\View\View;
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
            foreach (['paths', 'commands', 'schedule', 'routes'] as $name) {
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
        $this->assertSame("$root/tpl", $paths->getTemplatesDirectory());
        $this->assertSame("$root/var/compile", $paths->getCompileDirectory());
    }

    #[Test]
    public function it_refuses_a_paths_config_without_the_templates_key(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[]', paths: "['migrations' => 'm', 'compile' => 'c']");

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('config/paths.php must define "templates"');
        (new ContainerFactory($root))->create();
    }

    #[Test]
    public function it_refuses_a_paths_config_without_the_compile_key(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[]', paths: "['migrations' => 'm', 'templates' => 't']");

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('config/paths.php must define "compile"');
        (new ContainerFactory($root))->create();
    }

    #[Test]
    public function it_refuses_a_paths_config_without_the_css_key(): void
    {
        $root = $this->temporaryRoot(
            commands: '[]',
            schedule: '[]',
            paths: "['migrations' => 'm', 'templates' => 't', 'compile' => 'c', 'uploads' => 'u', 'public' => 'p']",
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('config/paths.php must define "css"');
        (new ContainerFactory($root))->create();
    }

    #[Test]
    public function it_resolves_the_css_file_from_the_config(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[]');

        $paths = (new ContainerFactory($root))->create()->get(Paths::class);

        $this->assertSame("$root/pub/app.css", $paths->getCssFile());
    }

    #[Test]
    public function it_builds_the_view_from_the_real_config(): void
    {
        $this->assertInstanceOf(View::class, $this->loadContainer()->get(View::class));
    }

    #[Test]
    public function it_builds_the_error_pages_from_the_real_config(): void
    {
        $this->assertInstanceOf(ErrorPages::class, $this->loadContainer()->get(ErrorPages::class));
    }

    #[Test]
    public function it_refuses_a_paths_config_without_the_migrations_key(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[]', paths: '[]');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must define "migrations"');
        (new ContainerFactory($root))->create();
    }

    #[Test]
    public function it_refuses_a_scheduled_command_that_is_not_registered(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[SyncCategoryViewsCommand::class => 10]');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('SyncCategoryViewsCommand is not registered');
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
    public function it_schedules_the_category_views_sync_every_ten_minutes_and_the_sitemap_daily(): void
    {
        $schedule = $this->loadContainer()->get(Schedule::class);

        $this->assertCount(2, $schedule->commands);
        $everyMinutes = [];
        foreach ($schedule->commands as $scheduled) {
            $everyMinutes[$scheduled->commandName] = $scheduled->everyMinutes;
        }
        $this->assertSame(['category-views:sync' => 10, 'sitemap:generate' => 24 * 60], $everyMinutes);
    }

    #[Test]
    public function it_builds_a_command_runner(): void
    {
        $this->assertInstanceOf(CommandRunner::class, $this->loadContainer()->get(CommandRunner::class));
    }

    #[Test]
    public function it_binds_a_recording_query_log_when_debug_is_on(): void
    {
        $this->withDebug('1', function (): void {
            $container = $this->loadContainer();

            $this->assertInstanceOf(RecordingQueryLog::class, $container->get(QueryLog::class));
            $this->assertSame($container->get(QueryLog::class), $container->get(QueryLog::class));
        });
    }

    #[Test]
    public function it_binds_a_null_query_log_when_debug_is_off(): void
    {
        $this->withDebug('0', function (): void {
            $this->assertInstanceOf(NullQueryLog::class, $this->loadContainer()->get(QueryLog::class));
        });
    }

    #[Test]
    public function it_builds_a_router_from_the_routes_config(): void
    {
        $this->assertInstanceOf(Router::class, $this->loadContainer()->get(Router::class));
    }

    #[Test]
    public function it_refuses_a_route_class_that_is_not_a_controller(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[]', routes: "['/x' => \\stdClass::class]");

        $this->expectException(LogicException::class);
        (new ContainerFactory($root))->create()->get(Router::class);
    }

    #[Test]
    public function it_shares_one_query_log_between_resolutions_when_debug_is_off(): void
    {
        $this->withDebug('0', function (): void {
            $container = $this->loadContainer();

            $this->assertSame($container->get(QueryLog::class), $container->get(QueryLog::class));
        });
    }

    #[Test]
    public function it_autowires_the_debug_switch(): void
    {
        $this->assertInstanceOf(Debug::class, $this->loadContainer()->get(Debug::class));
    }

    #[Test]
    public function it_refuses_a_route_class_that_is_not_a_controller_while_creating_the_container(): void
    {
        $root = $this->temporaryRoot(commands: '[]', schedule: '[]', routes: "['/x' => \\stdClass::class]");

        $this->expectException(LogicException::class);
        (new ContainerFactory($root))->create();
    }

    private function withDebug(string $value, \Closure $body): void
    {
        $saved = getenv('APP_DEBUG');
        putenv("APP_DEBUG=$value");
        try {
            $body();
        } finally {
            putenv($saved === false ? 'APP_DEBUG' : "APP_DEBUG=$saved");
        }
    }

    private function temporaryRoot(string $commands, string $schedule, string $paths = "['migrations' => 'migrations', 'templates' => 'tpl', 'compile' => 'var/compile', 'uploads' => 'up', 'public' => 'pub', 'css' => 'pub/app.css']", string $routes = '[]'): string
    {
        $root = sys_get_temp_dir() . '/blogy_root_' . getmypid() . '_' . bin2hex(random_bytes(3));
        mkdir("$root/config", 0777, true);
        $this->temporaryRoots[] = $root;
        $header = "<?php\ndeclare(strict_types=1);\nuse App\\Command\\SyncCategoryViewsCommand;\n";
        file_put_contents("$root/config/paths.php", "<?php\nreturn $paths;\n");
        file_put_contents("$root/config/commands.php", "{$header}return $commands;\n");
        file_put_contents("$root/config/schedule.php", "{$header}return $schedule;\n");
        file_put_contents("$root/config/routes.php", "<?php\nreturn $routes;\n");

        return $root;
    }

    private function loadContainer(): Container
    {
        return (new ContainerFactory($this->getPaths()->getRoot()))->create();
    }
}
