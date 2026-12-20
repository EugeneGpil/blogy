<?php

declare(strict_types=1);

namespace Tests\Ship\Fixture\Container;

final class WithUnion
{
    public function __construct(public readonly int|string $value)
    {
    }
}
