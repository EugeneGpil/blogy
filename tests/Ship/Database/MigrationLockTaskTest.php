<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use UnexpectedValueException;

final class MigrationLockTaskTest extends DatabaseTestCase
{
    #[Test]
    public function it_returns_what_the_work_returns(): void
    {
        $result = $this->migrationLockTask()->run(static fn(): array => ['a', 'b']);

        $this->assertSame(['a', 'b'], $result);
    }

    #[Test]
    public function it_holds_the_lock_while_the_work_runs(): void
    {
        $wasFreeInside = null;

        $this->migrationLockTask()->run(function () use (&$wasFreeInside): array {
            $wasFreeInside = $this->isMigrationLockFree();

            return [];
        });

        $this->assertFalse($wasFreeInside, 'another connection must not get the lock during the work');
    }

    #[Test]
    public function it_releases_the_lock_after_the_work(): void
    {
        $this->migrationLockTask()->run(static fn(): array => []);

        $this->assertTrue($this->isMigrationLockFree());
    }

    #[Test]
    public function it_releases_the_lock_and_rethrows_the_same_exception_when_the_work_throws(): void
    {
        $thrown = new UnexpectedValueException('boom');

        $caught = null;

        try {
            $this->migrationLockTask()->run(static function () use ($thrown): array {
                throw $thrown;
            });
        } catch (UnexpectedValueException $e) {
            $caught = $e;
        }

        $this->assertSame($thrown, $caught, 'the exception must pass through');

        $this->assertTrue($this->isMigrationLockFree());
    }

    #[Test]
    public function it_can_be_used_again_after_a_run(): void
    {
        $lock = $this->migrationLockTask();
        $lock->run(static fn(): array => ['first']);

        $this->assertSame(['second'], $lock->run(static fn(): array => ['second']));
    }

    #[Test]
    public function it_refuses_with_a_clear_message_and_does_not_run_the_work_while_another_connection_holds_the_lock(): void
    {
        $holder = $this->holdMigrationLockElsewhere();
        $hasRun = false;

        $recordRunMigration = static function () use (&$hasRun): array {
            $hasRun = true;

            return [];
        };

        $this->expectExceptionObject(new RuntimeException('another migrate is running'));
        try {
            $this->migrationLockTask()->run($recordRunMigration);
        } finally {
            $this->assertFalse($hasRun);
            $this->assertMigrationLockHeldBy($holder);
        }
    }
}
