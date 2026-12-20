<?php

declare(strict_types=1);

namespace App\Ship;

use App\Ship\Console\Command;
use App\Ship\Console\CommandRunner;
use App\Ship\Console\Schedule;
use App\Ship\Console\ScheduledCommand;
use App\Ship\Database\ConnectionFactory;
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
        $paths = new Paths($this->root, $migrationsFolder);
        $commands = require $paths->resolvePath('config/commands.php');
        $schedule = require $paths->resolvePath('config/schedule.php');

        $container = new Container();
        $container->bind(Paths::class, static fn(): Paths => $paths);
        $container->bind(
            PDO::class,
            static fn(Container $container): PDO => $container->get(ConnectionFactory::class)->createFromEnvironment(),
        );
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
            $runner = new CommandRunner(static fn(string $class): Command => $container->get($class));
            foreach ($commands as $commandClass => $description) {
                $runner->register(constant("$commandClass::NAME"), $commandClass, $description);
            }

            return $runner;
        });

        return $container;
    }
}
