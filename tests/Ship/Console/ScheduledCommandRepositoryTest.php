<?php

declare(strict_types=1);

namespace Tests\Ship\Console;

use App\Ship\Console\ScheduledCommandRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\Ship\Database\DatabaseTestCase;

final class ScheduledCommandRepositoryTest extends DatabaseTestCase
{
    private DateTimeImmutable $start;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->start = new DateTimeImmutable('2024-03-10 12:00:00');
    }

    #[Test]
    public function it_grants_the_first_claim_and_stores_the_time(): void
    {
        $repository = $this->repository();

        $this->assertTrue($repository->tryClaim('job', 10, $this->start));
        $this->assertSame('2024-03-10 12:00:00', $this->lastRunAt('job'));
    }

    #[Test]
    public function it_refuses_a_second_claim_at_the_same_moment(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start);

        $this->assertFalse($repository->tryClaim('job', 10, $this->start));
    }

    #[Test]
    public function it_refuses_a_claim_inside_the_interval_and_keeps_the_stored_time(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start);

        $this->assertFalse($repository->tryClaim('job', 10, $this->start->modify('+8 minutes 59 seconds')));
        $this->assertSame('2024-03-10 12:00:00', $this->lastRunAt('job'));
    }

    #[Test]
    public function it_grants_a_claim_nine_minutes_later_thanks_to_the_sixty_second_grace(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start);

        $this->assertTrue($repository->tryClaim('job', 10, $this->start->modify('+9 minutes')));
        $this->assertSame('2024-03-10 12:09:00', $this->lastRunAt('job'));
    }

    #[Test]
    public function it_still_grants_a_tick_that_lands_one_second_early_on_the_ten_minute_grid(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start->modify('+1 second'));

        $this->assertTrue($repository->tryClaim('job', 10, $this->start->modify('+10 minutes')));
    }

    #[Test]
    public function it_refuses_a_second_claim_right_after_a_granted_one(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start);
        $repository->tryClaim('job', 10, $this->start->modify('+10 minutes'));

        $this->assertFalse($repository->tryClaim('job', 10, $this->start->modify('+10 minutes')));
        $this->assertFalse($repository->tryClaim('job', 10, $this->start->modify('+10 minutes 1 second')));
    }

    #[Test]
    public function it_grants_a_claim_exactly_one_interval_later(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start);

        $this->assertTrue($repository->tryClaim('job', 10, $this->start->modify('+10 minutes')));
        $this->assertSame('2024-03-10 12:10:00', $this->lastRunAt('job'));
    }

    #[Test]
    public function it_measures_the_next_interval_from_the_last_grant(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start);
        $repository->tryClaim('job', 10, $this->start->modify('+10 minutes'));

        $this->assertFalse($repository->tryClaim('job', 10, $this->start->modify('+18 minutes 59 seconds')));
        $this->assertTrue($repository->tryClaim('job', 10, $this->start->modify('+20 minutes')));
    }

    #[Test]
    public function it_runs_once_after_downtime_without_catching_up(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start);
        $afterDowntime = $this->start->modify('+5 hours');

        $this->assertTrue($repository->tryClaim('job', 10, $afterDowntime));
        $this->assertFalse($repository->tryClaim('job', 10, $afterDowntime));
        $this->assertFalse($repository->tryClaim('job', 10, $afterDowntime->modify('+1 minute')));
    }

    #[Test]
    public function it_uses_the_interval_given_per_call(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 60, $this->start);

        $this->assertFalse($repository->tryClaim('job', 60, $this->start->modify('+58 minutes 59 seconds')));
        $this->assertTrue($repository->tryClaim('job', 60, $this->start->modify('+59 minutes')));
    }

    #[Test]
    public function it_keeps_different_job_names_independent(): void
    {
        $repository = $this->repository();

        $this->assertTrue($repository->tryClaim('first', 10, $this->start));
        $this->assertTrue($repository->tryClaim('second', 10, $this->start));
        $this->assertFalse($repository->tryClaim('first', 10, $this->start));
        $this->assertSame(2, $this->countRows('scheduled_commands'));
    }

    #[Test]
    public function it_treats_job_names_as_case_sensitive(): void
    {
        $repository = $this->repository();

        $this->assertTrue($repository->tryClaim('Job', 10, $this->start));
        $this->assertTrue($repository->tryClaim('job', 10, $this->start));
    }

    #[Test]
    public function it_lets_only_one_of_several_connections_win_a_due_job(): void
    {
        $claims = [];
        for ($i = 0; $i < 5; $i++) {
            $claims[] = $this->containerOnNewConnection()->get(ScheduledCommandRepository::class);
        }

        $results = array_map(fn(ScheduledCommandRepository $repository): bool => $repository->tryClaim('job', 10, $this->start), $claims);

        $this->assertSame(1, count(array_filter($results)), 'exactly one claim wins');
        $this->assertSame(1, $this->countRows('scheduled_commands'));
    }

    #[Test]
    public function it_lets_only_one_of_several_connections_win_after_the_interval_passed(): void
    {
        $this->repository()->tryClaim('job', 10, $this->start);
        $later = $this->start->modify('+30 minutes');
        $claims = [];
        for ($i = 0; $i < 5; $i++) {
            $claims[] = $this->containerOnNewConnection()->get(ScheduledCommandRepository::class);
        }

        $results = array_map(fn(ScheduledCommandRepository $repository): bool => $repository->tryClaim('job', 10, $later), $claims);

        $this->assertSame(1, count(array_filter($results)), 'exactly one claim wins');
    }

    #[Test]
    public function it_refuses_a_claim_when_the_stored_time_is_in_the_future(): void
    {
        $repository = $this->repository();
        $repository->tryClaim('job', 10, $this->start->modify('+1 hour'));

        $this->assertFalse($repository->tryClaim('job', 10, $this->start));
        $this->assertSame('2024-03-10 13:00:00', $this->lastRunAt('job'));
    }

    #[Test]
    public function it_grants_one_claim_per_interval_over_a_long_run_of_ticks(): void
    {
        $repository = $this->repository();
        $granted = 0;
        for ($minute = 0; $minute < 60; $minute++) {
            $granted += $repository->tryClaim('job', 10, $this->start->modify("+$minute minutes")) ? 1 : 0;
        }

        $this->assertSame(7, $granted, 'claims at minutes 0, 9, 18, 27, 36, 45 and 54');
    }

    private function repository(): ScheduledCommandRepository
    {
        return $this->container()->get(ScheduledCommandRepository::class);
    }

    private function lastRunAt(string $name): ?string
    {
        $value = $this->fetchValue('SELECT last_run_at FROM scheduled_commands WHERE name = ?', [$name]);

        return $value === false ? null : (string)$value;
    }
}
