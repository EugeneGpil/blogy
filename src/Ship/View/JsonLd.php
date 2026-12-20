<?php

declare(strict_types=1);

namespace App\Ship\View;

interface JsonLd
{
    /**
     * @return array<string, mixed>
     */
    public function getJsonLdData(): array;
}
