<?php

declare(strict_types=1);

namespace App\Ship;

use App\Ship\Console\Command;
use App\Ship\Console\CommandRunner;
use App\Ship\Console\Schedule;
use App\Ship\Console\ScheduledCommand;
use App\Ship\Database\ConnectionFactory;
use App\Ship\Database\NullQueryLog;
use App\Ship\Database\QueryLog;
use App\Ship\Database\RecordingQueryLog;
use App\Ship\Http\Controller;
use App\Ship\Http\ErrorPages;
use App\Ship\Http\Router;
use LogicException;
use PDO;

final class ContainerFactory
{
    public function __construct(private readonly string $root)
    {
    }

    public function create(): Container
    {
        $relativePaths = require "$this->root/config/paths.php";
        $migrationsFolder = $relativePaths['migrations'] ?? throw new LogicException('config/paths.php must define "migrations"');
        $templatesFolder = $relativePaths['templates'] ?? throw new LogicException('config/paths.php must define "templates"');
        $compileFolder = $relativePaths['compile'] ?? throw new LogicException('config/paths.php must define "compile"');
        $uploadsFolder = $relativePaths['uploads'] ?? throw new LogicException('config/paths.php must define "uploads"');
        $publicFolder = $relativePaths['public'] ?? throw new LogicException('config/paths.php must define "public"');
        $cssFile = $relativePaths['css'] ?? throw new LogicException('config/paths.php must define "css"');
        $paths = new Paths(
            root: $this->root,
            migrationsFolder: $migrationsFolder,
            templatesFolder: $templatesFolder,
            compileFolder: $compileFolder,
            uploadsFolder: $uploadsFolder,
            publicFolder: $publicFolder,
            cssFile: $cssFile,
        );
        $commands = require $paths->resolvePath('config/commands.php');
        $schedule = require $paths->resolvePath('config/schedule.php');
        $routes = require $paths->resolvePath('config/routes.php');
        foreach ($routes as $path => $controllerClass) {
            if (!is_subclass_of($controllerClass, Controller::class)) {
                throw new LogicException("route $path: $controllerClass does not implement " . Controller::class);
            }
        }

        $container = new Container();
        $container->bind(Paths::class, static fn(): Paths => $paths);
        $container->bind(
            PDO::class,
            static fn(Container $container): PDO => $container->get(ConnectionFactory::class)->createFromEnvironment(),
        );
        $container->bind(
            QueryLog::class,
            static fn(Container $container): QueryLog => $container->get(Debug::class)->isEnabled() ? new RecordingQueryLog() : new NullQueryLog(),
        );
        // Lazy on purpose: the controller, its Action and Database (which takes the PDO, so the connection
        // opens at construction) are built only when a route matches; an unknown path touches none of them.
        $container->bind(Router::class, static fn(Container $container): Router => new Router(
            $routes,
            /** @param class-string<Controller> $class @return Controller */
            static fn(string $class): Controller => $container->get($class),
            $container->get(ErrorPages::class),
        ));
        $container->bind(Schedule::class, static function () use ($schedule, $commands): Schedule {
            $scheduledCommands = [];
            foreach ($schedule as $commandClass => $everyMinutes) {
                if (!isset($commands[$commandClass])) {
                    throw new LogicException("scheduled command $commandClass is not registered in config/commands.php");
                }

                $scheduledCommands[] = new ScheduledCommand(constant("$commandClass::NAME"), $everyMinutes);
            }

            return new Schedule($scheduledCommands);
        });
        $container->bind(CommandRunner::class, static function (Container $container) use ($commands): CommandRunner {
            // Lazy on purpose: building every command up front would open a DB connection even for `list`.
            $runner = new CommandRunner(
                /** @param class-string<Command> $class @return Command */
                static fn(string $class): Command => $container->get($class),
            );
            foreach ($commands as $commandClass => $description) {
                $runner->register(
                    constant("$commandClass::NAME"),
                    $commandClass,
                    $description,
                    constant("$commandClass::ARGUMENTS"),
                );
            }

            return $runner;
        });

        return $container;
    }
}
