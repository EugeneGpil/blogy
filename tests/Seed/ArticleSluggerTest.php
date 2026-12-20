<?php

declare(strict_types=1);

namespace Tests\Seed;

use App\Seed\ArticleSlugger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArticleSluggerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function titles(): array
    {
        return [
            'plain title' => ['Golden River Story', 'golden-river-story'],
            'runs of separators collapse' => ['  A--B__c!! ', 'a-b-c'],
            'empty title' => ['', 'article'],
            'only punctuation' => ['!!!', 'article'],
            'non ascii letters are dropped' => ["\u{DC}n\u{EF} Caf\u{E9}", 'n-caf'],
        ];
    }

    #[Test]
    #[DataProvider('titles')]
    public function it_turns_a_title_into_a_slug(string $title, string $expected): void
    {
        $this->assertSame($expected, $this->slugger()->createUniqueSlug($title, []));
    }

    #[Test]
    public function it_adds_two_when_the_slug_is_taken(): void
    {
        $slug = $this->slugger()->createUniqueSlug('Golden River Story', ['golden-river-story' => true]);

        $this->assertSame('golden-river-story-2', $slug);
    }

    #[Test]
    public function it_adds_three_when_the_first_two_are_taken(): void
    {
        $taken = ['golden-river-story' => true, 'golden-river-story-2' => true];

        $this->assertSame('golden-river-story-3', $this->slugger()->createUniqueSlug('Golden River Story', $taken));
    }

    #[Test]
    public function it_suffixes_the_fallback_slug_when_it_is_taken(): void
    {
        $this->assertSame('article-2', $this->slugger()->createUniqueSlug('!!!', ['article' => true]));
    }

    #[Test]
    public function it_does_not_change_the_taken_list(): void
    {
        $taken = ['a' => true];

        $this->slugger()->createUniqueSlug('a', $taken);

        $this->assertSame(['a' => true], $taken);
    }

    #[Test]
    public function it_cuts_a_long_title_to_exactly_one_hundred_characters_without_a_trailing_hyphen(): void
    {
        $title = str_repeat('word ', 60);

        $slug = $this->slugger()->createUniqueSlug($title, []);

        $this->assertLessThanOrEqual(100, strlen($slug));
        $this->assertStringEndsNotWith('-', $slug);
        // Lower case words joined by single hyphens: "golden-river" -> match, "a--b" -> no match
        $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug);
    }

    #[Test]
    public function it_cuts_a_title_of_three_hundred_letters_to_one_hundred(): void
    {
        $slug = $this->slugger()->createUniqueSlug(str_repeat('a', 300), []);

        $this->assertSame(str_repeat('a', 100), $slug);
    }

    #[Test]
    public function it_keeps_the_suffixed_slug_within_one_hundred_characters(): void
    {
        $base = str_repeat('a', 100);

        $slug = $this->slugger()->createUniqueSlug(str_repeat('a', 300), [$base => true]);

        $this->assertLessThanOrEqual(100, strlen($slug));
        $this->assertStringEndsWith('-2', $slug);
        $this->assertNotSame($base, $slug);
    }

    #[Test]
    public function it_drops_the_hyphen_left_at_the_cut_when_the_hundredth_character_is_a_separator(): void
    {
        $slug = $this->slugger()->createUniqueSlug(str_repeat('a', 99) . ' bbb', []);

        $this->assertSame(str_repeat('a', 99), $slug);
    }

    #[Test]
    public function it_suffixes_a_cut_slug_without_a_double_hyphen(): void
    {
        $title = str_repeat('a', 97) . ' bbb';
        $base = str_repeat('a', 97) . '-bb';

        $slug = $this->slugger()->createUniqueSlug($title, [$base => true]);

        $this->assertSame(str_repeat('a', 97) . '-2', $slug);
    }

    #[Test]
    public function it_trims_a_hyphen_before_the_suffix_when_the_suffix_cut_lands_on_a_separator(): void
    {
        $base = str_repeat('a', 97) . '-bb';

        $slug = $this->slugger()->createUniqueSlug($base, [$base => true, str_repeat('a', 97) . '-2' => true]);

        $this->assertSame(str_repeat('a', 97) . '-3', $slug);
        // Double hyphen: "a--b" -> match, "a-b" -> no match
        $this->assertDoesNotMatchRegularExpression('/--/', $slug);
        $this->assertLessThanOrEqual(100, strlen($slug));
    }

    private function slugger(): ArticleSlugger
    {
        return new ArticleSlugger();
    }
}
