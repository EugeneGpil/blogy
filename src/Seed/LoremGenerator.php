<?php

declare(strict_types=1);

namespace App\Seed;

use Random\Randomizer;

final class LoremGenerator
{
    private const TITLE_WORDS_MIN = 3;
    private const TITLE_WORDS_MAX = 7;
    private const SENTENCE_WORDS_MIN = 6;
    private const SENTENCE_WORDS_MAX = 12;
    private const ANNOUNCE_SENTENCES_MIN = 1;
    private const ANNOUNCE_SENTENCES_MAX = 2;
    private const PARAGRAPHS_MIN = 4;
    private const PARAGRAPHS_MAX = 8;
    private const PARAGRAPH_SENTENCES_MIN = 3;
    private const PARAGRAPH_SENTENCES_MAX = 6;

    /** @var list<string> */
    private const WORDS = [
        'amber', 'anchor', 'april', 'archive', 'autumn', 'balance', 'bridge', 'bright', 'canvas', 'careful',
        'castle', 'circle', 'clear', 'cloud', 'compass', 'copper', 'corner', 'crystal', 'daily', 'delta',
        'detail', 'dream', 'eager', 'early', 'echo', 'engine', 'estate', 'evening', 'fabric', 'field',
        'flame', 'forest', 'future', 'garden', 'gentle', 'glass', 'golden', 'harbor', 'history', 'honest',
        'island', 'journey', 'kitchen', 'ladder', 'lantern', 'letter', 'light', 'market', 'meadow', 'memory',
        'mirror', 'morning', 'native', 'ocean', 'orchard', 'paper', 'pattern', 'planet', 'quiet', 'river',
        'rhythm', 'season', 'signal', 'silver', 'simple', 'spring', 'stone', 'story', 'summer', 'thread',
        'timber', 'travel', 'valley', 'velvet', 'village', 'window', 'winter', 'wonder', 'yellow', 'young',
    ];

    /** @var list<string> */
    private const CATEGORY_NAMES = [
        'Travel', 'Cooking', 'Gardening', 'Photography', 'Music', 'Cinema', 'Books', 'Science', 'Technology',
        'Health', 'Fitness', 'Fashion', 'Finance', 'Education', 'History', 'Sports', 'Nature', 'Architecture',
        'Design', 'Art', 'Business', 'Parenting', 'Pets', 'Cars', 'Crafts', 'Games', 'Astronomy', 'Wellness',
        'Careers', 'Languages', 'Philosophy', 'Politics', 'Economics', 'Psychology', 'Mathematics', 'Medicine',
        'Hiking', 'Cycling', 'Sailing', 'Baking', 'Coffee', 'Wine', 'Podcasts', 'Theatre', 'Poetry', 'Comics',
        'Robotics', 'Minimalism', 'Volunteering', 'Weather',
    ];

    public function createTitle(Randomizer $randomizer): string
    {
        $wordCount = $randomizer->getInt(self::TITLE_WORDS_MIN, self::TITLE_WORDS_MAX);

        return ucwords($this->createWords($randomizer, $wordCount));
    }

    public function createAnnounce(Randomizer $randomizer): string
    {
        $sentenceCount = $randomizer->getInt(self::ANNOUNCE_SENTENCES_MIN, self::ANNOUNCE_SENTENCES_MAX);

        return $this->createSentences($randomizer, $sentenceCount);
    }

    public function createContent(Randomizer $randomizer): string
    {
        $paragraphs = [];
        $paragraphCount = $randomizer->getInt(self::PARAGRAPHS_MIN, self::PARAGRAPHS_MAX);
        for ($index = 0; $index < $paragraphCount; $index++) {
            $sentenceCount = $randomizer->getInt(self::PARAGRAPH_SENTENCES_MIN, self::PARAGRAPH_SENTENCES_MAX);
            $paragraphs[] = $this->createSentences($randomizer, $sentenceCount);
        }

        return implode("\n\n", $paragraphs);
    }

    public function createCategoryName(int $position): string
    {
        return self::CATEGORY_NAMES[$position];
    }

    private function createSentences(Randomizer $randomizer, int $sentenceCount): string
    {
        $sentences = [];
        for ($index = 0; $index < $sentenceCount; $index++) {
            $wordCount = $randomizer->getInt(self::SENTENCE_WORDS_MIN, self::SENTENCE_WORDS_MAX);
            $sentences[] = ucfirst($this->createWords($randomizer, $wordCount)) . '.';
        }

        return implode(' ', $sentences);
    }

    private function createWords(Randomizer $randomizer, int $wordCount): string
    {
        $words = [];
        for ($index = 0; $index < $wordCount; $index++) {
            $words[] = self::WORDS[$randomizer->getInt(0, count(self::WORDS) - 1)];
        }

        return implode(' ', $words);
    }
}
