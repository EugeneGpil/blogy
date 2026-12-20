<?php

declare(strict_types=1);

namespace Tests\Ship\Fixture\Container;

final class WithNullableLeaf
{
    public function __construct(public readonly ?Leaf $leaf)
    {
    }
}
