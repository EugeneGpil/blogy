<?php

declare(strict_types=1);

namespace Tests\Ship;

use App\Ship\Debug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class DebugTest extends ServiceTestCase
{
    private string|false $saved = false;

    protected function setUp(): void
    {
        $this->saved = getenv('APP_DEBUG');
    }

    protected function tearDown(): void
    {
        putenv($this->saved === false ? 'APP_DEBUG' : "APP_DEBUG=$this->saved");
    }

    /**
     * @return array<string, array{0: string|null, 1: bool}>
     */
    public static function values(): array
    {
        return [
            'one' => ['1', true],
            'zero' => ['0', false],
            'unset' => [null, false],
            'word true' => ['true', false],
            'empty' => ['', false],
            'two' => ['2', false],
        ];
    }

    #[Test]
    #[DataProvider('values')]
    public function it_is_enabled_only_for_the_value_one(?string $value, bool $expected): void
    {
        putenv($value === null ? 'APP_DEBUG' : "APP_DEBUG=$value");

        $this->assertSame($expected, $this->getService(Debug::class)->isEnabled());
    }
}
