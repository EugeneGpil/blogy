<?php

declare(strict_types=1);

namespace Tests\Ship\Fixture\Container;

final class WithScalar
{
    public function __construct(public readonly string $path)
    {
    }
}
