<?php

declare(strict_types=1);

namespace Tests\Ship\Fixture\Container;

final class CircularA
{
    public function __construct(public readonly CircularB $other)
    {
    }
}
