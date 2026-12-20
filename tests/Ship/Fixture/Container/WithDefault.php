<?php

declare(strict_types=1);

namespace Tests\Ship\Fixture\Container;

final class WithDefault
{
    public function __construct(public readonly int $size = 30)
    {
    }
}
