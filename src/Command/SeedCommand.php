<?php

declare(strict_types=1);

namespace App\Command;

use App\Action\SeedBlogAction;
use App\Models\SeedOptions;
use App\Models\SeedResult;
use App\Ship\Console\Command;
use App\Ship\Console\CommandResult;
use App\Ship\Console\Input;
use DateTimeImmutable;

final class SeedCommand implements Command
{
    public const NAME = 'db:seed';
    public const ARGUMENTS = '[--categories=N] [--articles=N] [--seed=N] [--fresh]';

    public function __construct(
        private readonly SeedOptionsParser $optionsParser,
        private readonly SeedBlogAction $seedBlogAction,
    ) {
    }

    public function run(Input $input): CommandResult
    {
        $options = $this->optionsParser->parse($input->arguments);
        $result = $this->seed($options, new DateTimeImmutable());

        return CommandResult::output([
            sprintf('Seeded %d categories, %d articles in %.1f s', $result->categoryCount, $result->articleCount, $result->seconds),
        ]);
    }

    private function seed(SeedOptions $options, DateTimeImmutable $now): SeedResult
    {
        if ($options->isFresh) {
            return $this->seedBlogAction->replaceContent($options, $now);
        }

        return $this->seedBlogAction->seedIntoEmpty($options, $now);
    }
}
