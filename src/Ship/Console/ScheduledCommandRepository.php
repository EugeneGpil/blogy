<?php

declare(strict_types=1);

namespace App\Ship\Console;

use DateTimeImmutable;
use PDO;

final class ScheduledCommandRepository
{
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(private readonly PDO $pdo)
    {
    }

    // One statement decides alone who runs: rowCount is 1 on insert, 2 on update, 0 when not due or lost the race.
    public function tryClaim(string $commandName, int $everyMinutes, DateTimeImmutable $now): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO scheduled_commands (name, last_run_at) VALUES (?, ?) AS new
            ON DUPLICATE KEY UPDATE last_run_at = IF(scheduled_commands.last_run_at <= ?, new.last_run_at, scheduled_commands.last_run_at)',
        );
        $statement->execute([
            $commandName,
            $now->format(self::DATE_FORMAT),
            $now->modify("-$everyMinutes minutes")->format(self::DATE_FORMAT),
        ]);

        return $statement->rowCount() > 0;
    }
}
