<?php

declare(strict_types=1);

namespace App\Action;

use App\Models\SeedOptions;
use App\Models\SeedResult;
use App\Repository\SeedRepository;
use App\Seed\ArticleImageFiles;
use App\Task\DrawArticleImagesTask;
use App\Task\PlanSeedTask;
use Closure;
use DateTimeImmutable;
use RuntimeException;

final class SeedBlogAction
{
    public function __construct(
        private readonly SeedRepository $repository,
        private readonly ArticleImageFiles $files,
        private readonly PlanSeedTask $planSeedTask,
        private readonly DrawArticleImagesTask $drawArticleImagesTask,
    ) {
    }

    public function replaceContent(SeedOptions $options, DateTimeImmutable $now): SeedResult
    {
        return $this->seed($options, $now, function (): void {
            $this->repository->clearAll();
            $this->files->deleteAll();
        });
    }

    public function seedIntoEmpty(SeedOptions $options, DateTimeImmutable $now): SeedResult
    {
        return $this->seed($options, $now, function (): void {
            if ($this->repository->hasContent()) {
                throw new RuntimeException('the database already has content; run with --fresh to replace it (make seed-fresh)');
            }
        });
    }

    private function seed(SeedOptions $options, DateTimeImmutable $now, Closure $prepareStorage): SeedResult
    {
        $startNanoseconds = hrtime(true);

        $plan = $this->planSeedTask->run($options, $now);
        $prepareStorage();
        $imageCount = $this->drawArticleImagesTask->run($plan->articles);
        $this->repository->insertPlan($plan);

        return new SeedResult(
            categoryCount: count($plan->categories),
            articleCount: count($plan->articles),
            imageCount: $imageCount,
            seconds: (hrtime(true) - $startNanoseconds) / 1_000_000_000,
        );
    }
}
