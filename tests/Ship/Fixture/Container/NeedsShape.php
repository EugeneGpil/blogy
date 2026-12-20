<?php

declare(strict_types=1);

namespace Tests\Ship\Fixture\Container;

final class NeedsShape
{
    public function __construct(public readonly Shape $shape)
    {
    }
}
