<?php

declare(strict_types=1);

namespace App\Ship;

final readonly class Paths
{
    public function __construct(
        private string $root,
        private string $migrationsFolder,
    ) {
    }

    public function getRoot(): string
    {
        return $this->root;
    }

    public function getMigrationsDirectory(): string
    {
        return $this->resolvePath($this->migrationsFolder);
    }

    public function resolvePath(string $relative): string
    {
        return "$this->root/$relative";
    }
}
