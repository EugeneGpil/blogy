<?php

declare(strict_types=1);

namespace App\Task;

use App\Enum\ImageVariant;
use App\Models\SeedArticle;
use App\Models\SeedCategory;
use App\Models\SeedImage;
use App\Models\SeedOptions;
use App\Models\SeedPlan;
use App\Seed\ArticleImageFiles;
use App\Seed\ArticleSlugger;
use App\Seed\LoremGenerator;
use DateTimeImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class PlanSeedTask
{
    private const MAX_LINKS_PER_ARTICLE = 3;
    private const MAX_VIEWS = 5000;
    private const MAX_AGE_SECONDS = 365 * 24 * 60 * 60;
    private const MAX_GRADIENT_CHANNEL = 0xC0;

    public function __construct(
        private readonly LoremGenerator $lorem,
        private readonly ArticleSlugger $slugger,
    ) {
    }

    public function run(SeedOptions $options, DateTimeImmutable $now): SeedPlan
    {
        $randomizer = new Randomizer(new Mt19937($options->seed));

        $categories = [];
        for ($position = 0; $position < $options->categoryCount; $position++) {
            $categories[] = $this->planCategory($randomizer, $position);
        }

        $articles = [];
        $takenSlugs = [];
        for ($number = 1; $number <= $options->articleCount; $number++) {
            $article = $this->planArticle(
                randomizer: $randomizer,
                number: $number,
                categoryCount: $options->categoryCount,
                now: $now,
                takenSlugs: $takenSlugs,
            );
            $takenSlugs[$article->slug] = true;
            $articles[] = $article;
        }

        return new SeedPlan($categories, $articles);
    }

    private function planCategory(Randomizer $randomizer, int $position): SeedCategory
    {
        $name = $this->lorem->createCategoryName($position);

        return new SeedCategory(
            name: $name,
            slug: str_replace(' ', '-', strtolower($name)),
            description: $this->lorem->createAnnounce($randomizer),
        );
    }

    /**
     * @param array<string, true> $takenSlugs
     */
    private function planArticle(
        Randomizer $randomizer,
        int $number,
        int $categoryCount,
        DateTimeImmutable $now,
        array $takenSlugs,
    ): SeedArticle {
        $title = $this->lorem->createTitle($randomizer);
        $announce = $this->lorem->createAnnounce($randomizer);
        $content = $this->lorem->createContent($randomizer);
        $views = $randomizer->getInt(0, self::MAX_VIEWS);
        $ageSeconds = $randomizer->getInt(0, self::MAX_AGE_SECONDS);
        $categoryPositions = $this->pickCategoryPositions($randomizer, $categoryCount);
        $gradientStart = $this->pickGradientColor($randomizer);
        $gradientEnd = $this->pickGradientColor($randomizer);

        return new SeedArticle(
            number: $number,
            slug: $this->slugger->createUniqueSlug($title, $takenSlugs),
            title: $title,
            announce: $announce,
            content: $content,
            views: $views,
            publishedAt: $now->modify("-$ageSeconds seconds"),
            categoryPositions: $categoryPositions,
            gradientStart: $gradientStart,
            gradientEnd: $gradientEnd,
            images: $this->planImages($number),
        );
    }

    /**
     * @param Randomizer $randomizer
     * @param int $categoryCount
     * @return list<int>
     */
    private function pickCategoryPositions(Randomizer $randomizer, int $categoryCount): array
    {
        $highestLinkablePosition = $categoryCount - 2;
        $linkCount = $randomizer->getInt(1, min(self::MAX_LINKS_PER_ARTICLE, $categoryCount - 1));
        $picked = [];
        while (count($picked) < $linkCount) {
            $picked[$randomizer->getInt(0, $highestLinkablePosition)] = true;
        }

        $positions = array_keys($picked);
        sort($positions);

        return $positions;
    }

    private function pickGradientColor(Randomizer $randomizer): int
    {
        $red = $randomizer->getInt(0, self::MAX_GRADIENT_CHANNEL);
        $green = $randomizer->getInt(0, self::MAX_GRADIENT_CHANNEL);
        $blue = $randomizer->getInt(0, self::MAX_GRADIENT_CHANNEL);

        return ($red << 16) | ($green << 8) | $blue;
    }

    /**
     * @param int $number
     * @return list<SeedImage>
     */
    private function planImages(int $number): array
    {
        return array_map(
            static fn(ImageVariant $variant): SeedImage => new SeedImage(
                variant: $variant,
                path: ArticleImageFiles::PUBLIC_PREFIX . "$number-$variant->value.{$variant->getExtension()}",
                width: $variant->getWidth(),
                height: $variant->getHeight(),
            ),
            ImageVariant::cases(),
        );
    }
}
