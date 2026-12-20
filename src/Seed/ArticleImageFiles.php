<?php

declare(strict_types=1);

namespace App\Seed;

use App\Enum\ImageFormat;
use App\Models\ImageFile;
use App\Ship\Paths;
use DirectoryIterator;
use Generator;
use InvalidArgumentException;
use RuntimeException;

final class ArticleImageFiles
{
    public const PUBLIC_PREFIX = ImageFile::PUBLIC_UPLOADS_PREFIX . 'articles/';

    public function __construct(private readonly Paths $paths)
    {
    }

    public function resolveFile(string $publicPath): string
    {
        $name = substr($publicPath, strlen(self::PUBLIC_PREFIX));
        $isInsideFolder = str_starts_with($publicPath, self::PUBLIC_PREFIX)
            && !in_array($name, ['', '.', '..'], true)
            && $name === basename($name);
        if (!$isInsideFolder) {
            throw new InvalidArgumentException('image path must be a file under ' . self::PUBLIC_PREFIX . ", got $publicPath");
        }

        return $this->getDirectory() . "/$name";
    }

    public function write(string $file, string $bytes): void
    {
        $directory = dirname($file);
        // The filesystem calls below warn before returning false; the exception is the one report.
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("cannot create the folder $directory");
        }

        if (@file_put_contents($file, $bytes) === false) {
            throw new RuntimeException("cannot write the file $file");
        }
    }

    public function deleteAll(): int
    {
        $deletedCount = 0;
        foreach ($this->listImageFiles() as $file) {
            if (!@unlink($file)) {
                throw new RuntimeException("cannot delete the file $file");
            }

            $deletedCount++;
        }

        return $deletedCount;
    }

    /**
     * @return Generator<int, string>
     */
    private function listImageFiles(): Generator
    {
        $directory = $this->getDirectory();
        if (is_link($directory) || !is_dir($directory)) {
            return;
        }

        foreach (new DirectoryIterator($directory) as $entry) {
            $isImageFile = $entry->isFile()
                && !$entry->isLink()
                && ImageFormat::tryFrom($entry->getExtension()) !== null;
            if ($isImageFile) {
                yield $entry->getPathname();
            }
        }
    }

    private function getDirectory(): string
    {
        return $this->paths->getUploadsDirectory() . '/articles';
    }
}
