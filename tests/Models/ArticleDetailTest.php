<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\ArticleDetail;
use App\Models\ArticleImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArticleDetailTest extends TestCase
{
    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function contents(): array
    {
        return [
            'two paragraphs' => ["a\n\nb", ['a', 'b']],
            'one paragraph' => ['a', ['a']],
            'empty' => ['', []],
            'extra blank lines' => ["a\n\n\n\nb", ['a', 'b']],
            'windows line breaks' => ["a\r\n\r\nb", ['a', 'b']],
            'parts are trimmed' => ["  a  \n\n  b\t", ['a', 'b']],
            'three paragraphs' => ["a\n\nb\n\nc", ['a', 'b', 'c']],
        ];
    }

    /**
     * @param string $content
     * @param list<string> $expected
     */
    #[Test]
    #[DataProvider('contents')]
    public function it_splits_the_content_into_paragraphs(string $content, array $expected): void
    {
        $article = new ArticleDetail(
            id: 1,
            slug: 'a',
            title: 'T',
            announce: 'A',
            content: $content,
            views: 0,
            publishedAt: null,
            images: new ArticleImages(null, null, null, null),
        );

        $this->assertSame($expected, $article->splitParagraphs());
    }
}
