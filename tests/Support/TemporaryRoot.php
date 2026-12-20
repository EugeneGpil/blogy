<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class TemporaryRoot
{
    private readonly string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir() . '/blogy_root_' . getmypid() . '_' . bin2hex(random_bytes(4));
        mkdir($this->path, 0777, true);
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getUploadsDirectory(): string
    {
        return "$this->path/public/uploads";
    }

    public function getArticlesDirectory(): string
    {
        return $this->getUploadsDirectory() . '/articles';
    }

    public function createArticlesDirectory(): void
    {
        if (!is_dir($this->getArticlesDirectory())) {
            mkdir($this->getArticlesDirectory(), 0777, true);
        }
    }

    public function writeArticleFile(string $name, string $bytes = 'x'): string
    {
        $this->createArticlesDirectory();
        $file = $this->getArticlesDirectory() . "/$name";
        file_put_contents($file, $bytes);

        return $file;
    }

    /**
     * @return list<string> sorted file names found in the articles folder
     */
    public function listArticleFiles(): array
    {
        if (!is_dir($this->getArticlesDirectory())) {
            return [];
        }

        $names = array_values(array_diff(scandir($this->getArticlesDirectory()) ?: [], ['.', '..']));
        sort($names);

        return $names;
    }

    public function remove(): void
    {
        if (!is_dir($this->path)) {
            return;
        }

        $this->unlockDirectories();

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $location = $item->getPathname();
            if ($item->isLink()) {
                unlink($location);
                continue;
            }
            chmod($location, 0777);
            $item->isDir() ? rmdir($location) : unlink($location);
        }
        rmdir($this->path);
    }

    private function unlockDirectories(): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        chmod($this->path, 0777);
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                chmod($item->getPathname(), 0777);
            }
        }
    }
}
