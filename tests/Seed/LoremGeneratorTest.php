<?php

declare(strict_types=1);

namespace Tests\Seed;

use App\Seed\LoremGenerator;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\ServiceTestCase;

final class LoremGeneratorTest extends ServiceTestCase
{
    private const SAMPLES = 200;

    #[Test]
    public function it_makes_a_capitalised_title_of_three_to_seven_words_without_a_period(): void
    {
        $random = $this->randomizerWithSeed(1);

        for ($i = 0; $i < self::SAMPLES; $i++) {
            $title = $this->generator()->createTitle($random);

            $this->assertGreaterThanOrEqual(3, count(explode(' ', $title)), $title);
            $this->assertLessThanOrEqual(7, count(explode(' ', $title)), $title);
            $this->assertSame(ucfirst($title), $title);
            $this->assertStringEndsNotWith('.', $title);
            $this->assertLessThanOrEqual(255, strlen($title));
        }
    }

    #[Test]
    public function it_makes_an_announce_of_one_or_two_sentences_within_the_column_limit(): void
    {
        $random = $this->randomizerWithSeed(2);

        for ($i = 0; $i < self::SAMPLES; $i++) {
            $announce = $this->generator()->createAnnounce($random);

            $this->assertStringEndsWith('.', $announce);
            $this->assertContains($this->countSentences($announce), [1, 2], $announce);
            $this->assertLessThanOrEqual(500, strlen($announce));
        }
    }

    #[Test]
    public function it_makes_content_of_four_to_eight_paragraphs_of_three_to_six_sentences(): void
    {
        $random = $this->randomizerWithSeed(3);

        for ($i = 0; $i < 30; $i++) {
            $content = $this->generator()->createContent($random);
            $paragraphs = explode("\n\n", $content);

            $this->assertSame(trim($content), $content, 'no leading or trailing blank');
            $this->assertGreaterThanOrEqual(4, count($paragraphs));
            $this->assertLessThanOrEqual(8, count($paragraphs));
            foreach ($paragraphs as $paragraph) {
                $this->assertNotSame('', $paragraph);
                $this->assertGreaterThanOrEqual(3, $this->countSentences($paragraph), $paragraph);
                $this->assertLessThanOrEqual(6, $this->countSentences($paragraph), $paragraph);
            }
        }
    }

    #[Test]
    public function it_makes_unique_non_empty_category_names_for_the_first_fifty_positions(): void
    {
        $names = [];

        for ($position = 0; $position < 50; $position++) {
            $name = $this->generator()->createCategoryName($position);

            $this->assertNotSame('', $name);
            $this->assertLessThanOrEqual(100, strlen($name));
            $names[] = $name;
        }

        $this->assertCount(50, array_unique($names));
    }

    #[Test]
    public function it_writes_ascii_only(): void
    {
        $random = $this->randomizerWithSeed(5);

        $texts = [$this->generator()->createTitle($random), $this->generator()->createAnnounce($random), $this->generator()->createContent($random), $this->generator()->createCategoryName(0)];

        foreach ($texts as $text) {
            $this->assertMatchesRegularExpression('/^[\x20-\x7E\n]+$/', $text);
        }
    }

    #[Test]
    public function it_repeats_itself_for_the_same_seed_and_call_order(): void
    {
        $first = $this->randomizerWithSeed(7);
        $second = $this->randomizerWithSeed(7);

        $generator = $this->generator();

        $this->assertSame($generator->createTitle($first), $generator->createTitle($second));
        $this->assertSame($generator->createAnnounce($first), $generator->createAnnounce($second));
        $this->assertSame($generator->createContent($first), $generator->createContent($second));
        $this->assertSame($generator->createCategoryName(3), $generator->createCategoryName(3));
    }

    #[Test]
    public function it_gives_different_titles_for_different_seeds(): void
    {
        $this->assertNotSame(
            $this->generator()->createTitle($this->randomizerWithSeed(1)),
            $this->generator()->createTitle($this->randomizerWithSeed(2)),
        );
    }

    private function generator(): LoremGenerator
    {
        return $this->getService(LoremGenerator::class);
    }

    private function randomizerWithSeed(int $seed): Randomizer
    {
        return new Randomizer(new Mt19937($seed));
    }

    private function countSentences(string $text): int
    {
        return substr_count($text, '.');
    }
}
