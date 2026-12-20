<?php

declare(strict_types=1);

namespace Tests\Task;

use App\Enum\ImageVariant;
use App\Models\SeedOptions;
use App\Models\SeedPlan;
use App\Seed\ArticleSlugger;
use App\Task\PlanSeedTask;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class PlanSeedTaskTest extends ServiceTestCase
{
    #[Test]
    public function it_plans_five_categories_sixty_articles_and_two_hundred_forty_images_by_default(): void
    {
        $plan = $this->plan();

        $this->assertCount(5, $plan->categories);
        $this->assertCount(60, $plan->articles);
        $this->assertSame(240, $this->countImages($plan));
    }

    #[Test]
    public function it_gives_equal_plans_for_the_same_seed_and_time(): void
    {
        $this->assertEquals($this->plan(), $this->plan());
    }

    #[Test]
    public function it_gives_different_titles_for_a_different_seed(): void
    {
        $first = array_map(static fn($article): string => $article->title, $this->plan(seed: 42)->articles);
        $second = array_map(static fn($article): string => $article->title, $this->plan(seed: 43)->articles);

        $this->assertNotSame($first, $second);
    }

    #[Test]
    public function it_links_no_article_to_the_last_category(): void
    {
        $plan = $this->plan();
        $last = count($plan->categories) - 1;

        foreach ($plan->articles as $article) {
            $this->assertNotContains($last, $article->categoryPositions);
        }
    }

    #[Test]
    public function it_links_every_article_to_position_zero_when_there_are_two_categories(): void
    {
        $plan = $this->plan(categories: 2, articles: 30);

        foreach ($plan->articles as $article) {
            $this->assertSame([0], $article->categoryPositions);
        }
    }

    #[Test]
    public function it_gives_each_article_distinct_ascending_positions_below_the_last_category(): void
    {
        $plan = $this->plan(categories: 6, articles: 300);

        foreach ($plan->articles as $article) {
            $positions = $article->categoryPositions;
            $this->assertGreaterThanOrEqual(1, count($positions));
            $this->assertLessThanOrEqual(3, count($positions));
            $sorted = array_values(array_unique($positions));
            sort($sorted);
            $this->assertSame($sorted, $positions, 'distinct and ascending');
            foreach ($positions as $position) {
                $this->assertGreaterThanOrEqual(0, $position);
                $this->assertLessThanOrEqual(4, $position);
            }
        }
    }

    #[Test]
    public function it_gives_three_categories_at_most_two_positions(): void
    {
        $plan = $this->plan(categories: 3, articles: 200);

        foreach ($plan->articles as $article) {
            $this->assertLessThanOrEqual(2, count($article->categoryPositions));
            foreach ($article->categoryPositions as $position) {
                $this->assertLessThanOrEqual(1, $position);
            }
        }
    }

    #[Test]
    public function it_publishes_within_the_last_year_and_keeps_views_in_range(): void
    {
        $now = $this->now();
        $oldest = $now->modify('-365 days');

        foreach ($this->plan(articles: 300)->articles as $article) {
            $this->assertGreaterThanOrEqual($oldest->getTimestamp(), $article->publishedAt->getTimestamp());
            $this->assertLessThanOrEqual($now->getTimestamp(), $article->publishedAt->getTimestamp());
            $this->assertGreaterThanOrEqual(0, $article->views);
            $this->assertLessThanOrEqual(5000, $article->views);
        }
    }

    #[Test]
    public function it_numbers_articles_from_one_in_order(): void
    {
        $numbers = array_map(static fn($article): int => $article->number, $this->plan()->articles);

        $this->assertSame(range(1, 60), $numbers);
    }

    #[Test]
    public function it_makes_unique_valid_slugs_and_unique_names_and_short_descriptions(): void
    {
        $plan = $this->plan(categories: 50, articles: 5);
        $slugs = array_map(static fn($category): string => $category->slug, $plan->categories);
        $names = array_map(static fn($category): string => $category->name, $plan->categories);

        $this->assertCount(50, array_unique($slugs));
        $this->assertCount(50, array_unique($names));
        foreach ($plan->categories as $category) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $category->slug);
            $this->assertLessThanOrEqual(500, strlen($category->description));
        }
    }

    #[Test]
    public function it_plans_four_distinct_images_per_article_with_the_variant_sizes_and_paths(): void
    {
        foreach ($this->plan()->articles as $article) {
            $this->assertCount(4, $article->images);
            $variants = array_map(static fn($image): ImageVariant => $image->variant, $article->images);
            $this->assertCount(4, array_unique(array_map(static fn(ImageVariant $variant): string => $variant->value, $variants)));
            foreach ($article->images as $image) {
                $this->assertSame(
                    "/uploads/articles/$article->number-{$image->variant->value}.{$image->variant->getExtension()}",
                    $image->path,
                );
                $this->assertSame($image->variant->getWidth(), $image->width);
                $this->assertSame($image->variant->getHeight(), $image->height);
            }
        }
    }

    #[Test]
    public function it_keeps_gradient_colours_dark_enough_for_white_text(): void
    {
        foreach ($this->plan(articles: 200)->articles as $article) {
            foreach ([$article->gradientStart, $article->gradientEnd] as $colour) {
                $this->assertGreaterThanOrEqual(0, $colour);
                $this->assertLessThanOrEqual(0xFFFFFF, $colour);
                $this->assertLessThanOrEqual(0xC0, ($colour >> 16) & 0xFF);
                $this->assertLessThanOrEqual(0xC0, ($colour >> 8) & 0xFF);
                $this->assertLessThanOrEqual(0xC0, $colour & 0xFF);
            }
        }
    }

    #[Test]
    public function it_keeps_titles_announces_and_content_within_the_column_limits(): void
    {
        foreach ($this->plan()->articles as $article) {
            $this->assertNotSame('', $article->title);
            $this->assertLessThanOrEqual(255, strlen($article->title));
            $this->assertLessThanOrEqual(500, strlen($article->announce));
            $this->assertNotSame('', $article->content);
        }
    }

    #[Test]
    public function it_gives_every_article_a_unique_slug_the_router_accepts(): void
    {
        $slugs = array_map(static fn($article): string => $article->slug, $this->plan(articles: 300)->articles);

        $this->assertCount(300, array_unique($slugs));
        foreach ($slugs as $slug) {
            // Matches a router slug: lower case a-z0-9 words joined by single hyphens, 1-100 chars: "php-8" -> match
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug);
            $this->assertLessThanOrEqual(100, strlen($slug));
        }
    }

    #[Test]
    public function it_derives_every_slug_from_its_title_with_at_most_a_numeric_suffix(): void
    {
        $slugger = new ArticleSlugger();

        foreach ($this->plan(articles: 300)->articles as $article) {
            $base = $slugger->createUniqueSlug($article->title, []);
            // Matches the title slug with an optional counter: "x" or "x-2" -> match
            $this->assertMatchesRegularExpression('/^' . preg_quote($base, '/') . '(-\\d+)?$/', $article->slug);
        }
    }

    #[Test]
    public function it_plans_the_same_slugs_for_the_same_seed(): void
    {
        $slugsOf = static fn(SeedPlan $plan): array => array_map(static fn($article): string => $article->slug, $plan->articles);

        $this->assertSame($slugsOf($this->plan(articles: 100)), $slugsOf($this->plan(articles: 100)));
    }

    private function plan(int $categories = 5, int $articles = 60, int $seed = 42): SeedPlan
    {
        $options = new SeedOptions(categoryCount: $categories, articleCount: $articles, seed: $seed, isFresh: false);

        return $this->getService(PlanSeedTask::class)->run($options, $this->now());
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-06-15 12:00:00');
    }

    private function countImages(SeedPlan $plan): int
    {
        return array_sum(array_map(static fn($article): int => count($article->images), $plan->articles));
    }
}
