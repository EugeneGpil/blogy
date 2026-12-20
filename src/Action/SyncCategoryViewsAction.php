<?php

declare(strict_types=1);

namespace App\Action;

use App\Repository\CategoryViewsRepository;
use InvalidArgumentException;

final class SyncCategoryViewsAction
{
    public function __construct(
        private readonly CategoryViewsRepository $repository,
        private readonly int $batchSize = 5000,
    ) {
        if ($batchSize < 1) {
            throw new InvalidArgumentException("batch size must be at least 1, got $batchSize");
        }
    }

    public function run(): int
    {
        $maxArticleId = $this->repository->findMaxArticleId();
        $rowsChanged = 0;
        for ($from = 0; $from < $maxArticleId; $from += $this->batchSize) {
            $rowsChanged += $this->repository->syncRange($from, $from + $this->batchSize);
        }

        return $rowsChanged;
    }
}
