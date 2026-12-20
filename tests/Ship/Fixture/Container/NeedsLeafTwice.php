<?php

declare(strict_types=1);

namespace Tests\Ship\Fixture\Container;

final class NeedsLeafTwice
{
    public function __construct(public readonly NeedsLeaf $first, public readonly Leaf $second)
    {
    }
}
