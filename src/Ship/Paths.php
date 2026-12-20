<?php

declare(strict_types=1);

namespace App\Ship;

final readonly class Paths
{
    public function __construct(
        private string $root,
        private string $migrationsFolder,
        private string $templatesFolder,
        private string $compileFolder,
        private string $uploadsFolder,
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

    public function getTemplatesDirectory(): string
    {
        return $this->resolvePath($this->templatesFolder);
    }

    public function getCompileDirectory(): string
    {
        return $this->resolvePath($this->compileFolder);
    }

    public function getUploadsDirectory(): string
    {
        return $this->resolvePath($this->uploadsFolder);
    }

    public function resolvePath(string $relative): string
    {
        return "$this->root/$relative";
    }
}
