<?php

declare(strict_types=1);

namespace App\Ship\Database;

use Closure;
use RuntimeException;

final class MigrationLockTask
{
    public function __construct(
        private readonly SchemaRepository $schema,
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function run(Closure $work): mixed
    {
        if (!$this->schema->tryAcquireLock($this->timeoutSeconds)) {
            throw new RuntimeException('another migrate is running');
        }

        try {
            return $work();
        } finally {
            $this->schema->releaseLock();
        }
    }
}
