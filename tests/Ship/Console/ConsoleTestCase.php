<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

use Tests\Ship\Database\DatabaseTestCase;

abstract class ConsoleTestCase extends DatabaseTestCase
{
    /**
     * @param array<string, string> $envOverrides
     * @param list<string> $envRemovals
     * @return ProcessResult
     */
    protected function runMigrate(array $envOverrides = [], array $envRemovals = []): ProcessResult
    {
        return $this->runConsole('migrate', [], $envOverrides, $envRemovals);
    }

    /**
     * @param string $commandName
     * @param list<string> $arguments
     * @param array<string, string> $envOverrides
     * @param list<string> $envRemovals
     * @return ProcessResult
     */
    protected function runConsole(string $commandName, array $arguments = [], array $envOverrides = [], array $envRemovals = []): ProcessResult
    {
        return $this->runWords([$commandName, ...$arguments], $envOverrides, $envRemovals);
    }

    /**
     * @param list<string> $commandLine
     * @param array<string, string> $envOverrides
     * @param list<string> $envRemovals
     * @return ProcessResult
     */
    protected function runWords(array $commandLine, array $envOverrides = [], array $envRemovals = []): ProcessResult
    {
        $env = array_merge(
            $this->inheritedEnv(),
            [
                'APP_URL' => '',
                'DB_HOST' => $this->readEnv('DB_HOST') ?? '127.0.0.1',
                'DB_PORT' => $this->readEnv('DB_PORT') ?? '3306',
                'DB_DATABASE' => $this->databaseName(),
                'DB_USERNAME' => $this->readEnv('DB_USERNAME') ?? '',
                'DB_PASSWORD' => $this->readEnv('DB_PASSWORD') ?? '',
            ],
            $envOverrides,
        );
        foreach ($envRemovals as $name) {
            unset($env[$name]);
        }

        $root = $this->getPaths()->getRoot();
        $command = [PHP_BINARY, "$root/bin/console.php", ...$commandLine];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
        $this->assertIsResource($process, 'bin/console.php must start');

        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return new ProcessResult(proc_close($process), $stdout, $stderr);
    }
}
