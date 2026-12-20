<?php

declare(strict_types=1);

namespace Tests\Ship\Fixture\Container;

final class WithMixed
{
    public function __construct(public readonly mixed $value)
    {
    }
}
