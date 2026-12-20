<?php

declare(strict_types=1);

namespace Tests\Command;

use App\Command\SeedOptionsParser;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class SeedOptionsParserTest extends ServiceTestCase
{
    #[Test]
    public function it_uses_the_defaults_without_arguments(): void
    {
        $options = $this->parser()->parse([]);

        $this->assertSame(5, $options->categoryCount);
        $this->assertSame(60, $options->articleCount);
        $this->assertSame(42, $options->seed);
        $this->assertFalse($options->isFresh);
    }

    #[Test]
    public function it_reads_all_four_options(): void
    {
        $options = $this->parser()->parse(['--categories=7', '--articles=123', '--seed=99', '--fresh']);

        $this->assertSame(7, $options->categoryCount);
        $this->assertSame(123, $options->articleCount);
        $this->assertSame(99, $options->seed);
        $this->assertTrue($options->isFresh);
    }

    #[Test]
    public function it_accepts_the_options_in_any_order(): void
    {
        $options = $this->parser()->parse(['--fresh', '--seed=1', '--articles=2', '--categories=3']);

        $this->assertSame([3, 2, 1, true], [$options->categoryCount, $options->articleCount, $options->seed, $options->isFresh]);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function validBoundaries(): array
    {
        return [
            'categories lower' => ['--categories=2', 'categoryCount:2'],
            'categories upper' => ['--categories=50', 'categoryCount:50'],
            'articles lower' => ['--articles=1', 'articleCount:1'],
            'articles upper' => ['--articles=5000', 'articleCount:5000'],
            'seed zero' => ['--seed=0', 'seed:0'],
            'seed upper' => ['--seed=4294967295', 'seed:4294967295'],
        ];
    }

    #[Test]
    #[DataProvider('validBoundaries')]
    public function it_accepts_the_range_boundaries(string $argument, string $expected): void
    {
        [$field, $value] = explode(':', $expected);

        $options = $this->parser()->parse([$argument]);

        $this->assertSame((int)$value, $options->$field);
    }

    /**
     * @return array<string, array{0: list<string>}>
     */
    public static function invalidArguments(): array
    {
        return [
            'categories 1' => [['--categories=1']],
            'categories 0' => [['--categories=0']],
            'categories 51' => [['--categories=51']],
            'articles 0' => [['--articles=0']],
            'articles 5001' => [['--articles=5001']],
            'seed -1' => [['--seed=-1']],
            'seed 4294967296' => [['--seed=4294967296']],
            'letters' => [['--categories=abc']],
            'decimal' => [['--categories=5.5']],
            'empty value' => [['--categories=']],
            'digits then letters' => [['--articles=05x']],
            'seed letters' => [['--seed=abc']],
            'unknown option' => [['--bogus=1']],
            'no leading dashes' => [['categories=5']],
            'fresh with a value' => [['--fresh=1']],
            'duplicate seed' => [['--seed=1', '--seed=2']],
            'space instead of equals' => [['--categories 5']],
            'plus sign' => [['--articles=+5']],
            'surrounding space' => [['--articles= 5']],
            'hex' => [['--seed=0x10']],
            'uppercase option' => [['--FRESH']],
            'empty argument' => [['']],
            'duplicate categories' => [['--categories=3', '--categories=4']],
            'huge number' => [['--articles=99999999999999999999']],
            'duplicate fresh' => [['--fresh', '--fresh']],
        ];
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('invalidArguments')]
    public function it_rejects_invalid_arguments(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->parser()->parse($arguments);
    }

    private function parser(): SeedOptionsParser
    {
        return $this->getService(SeedOptionsParser::class);
    }
}
