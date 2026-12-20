<?php

declare(strict_types=1);

namespace App\Seo;

use App\Ship\Paths;
use Closure;
use RuntimeException;
use Throwable;
use XMLWriter;

final class SitemapFiles
{
    private const string NAMESPACE_URI = 'http://www.sitemaps.org/schemas/sitemap/0.9';
    private const int FLUSH_EVERY = 1000;

    public function __construct(
        private readonly Paths $paths,
        private readonly SitemapFileName $sitemapFileName,
    ) {
    }

    /**
     * @param string $fileName
     * @param iterable<string> $locations
     * @return int
     */
    public function writeUrlSet(string $fileName, iterable $locations): int
    {
        return $this->writeLocations($fileName, 'urlset', 'url', $locations);
    }

    /**
     * @param string $fileName
     * @param list<string> $locations
     */
    public function writeIndex(string $fileName, array $locations): void
    {
        $this->writeLocations($fileName, 'sitemapindex', 'sitemap', $locations);
    }

    public function writeRobots(string $sitemapIndexUrl): void
    {
        $content = "User-agent: *\nDisallow:\n\nSitemap: $sitemapIndexUrl\n";
        $this->replaceFile($this->sitemapFileName->robots(), static function (string $tempPath) use ($content): void {
            if (file_put_contents($tempPath, $content) === false) {
                throw new RuntimeException("cannot write $tempPath");
            }
        });
    }

    /**
     * @param list<string> $keepFileNames
     * @return int
     */
    public function removeStale(array $keepFileNames): int
    {
        $directory = $this->paths->getPublicDirectory();
        $removed = 0;
        foreach (glob("$directory/" . $this->sitemapFileName->getChildGlob()) ?: [] as $path) {
            if (in_array(basename($path), $keepFileNames, true)) {
                continue;
            }

            if (!unlink($path)) {
                throw new RuntimeException("cannot remove $path");
            }
            $removed++;
        }

        return $removed;
    }

    /**
     * @param string $fileName
     * @param string $rootElement
     * @param string $itemElement
     * @param iterable<string> $locations
     * @return int
     */
    private function writeLocations(string $fileName, string $rootElement, string $itemElement, iterable $locations): int
    {
        $count = 0;
        $this->replaceFile($fileName, function (string $tempPath) use ($rootElement, $itemElement, $locations, &$count): void {
            $xml = new XMLWriter();
            if (!$xml->openUri($tempPath)) {
                throw new RuntimeException("cannot open $tempPath");
            }
            $xml->setIndent(true);
            $xml->setIndentString('  ');
            $xml->startDocument('1.0', 'UTF-8');
            $xml->startElement($rootElement);
            $xml->writeAttribute('xmlns', self::NAMESPACE_URI);
            foreach ($locations as $location) {
                $xml->startElement($itemElement);
                $xml->writeElement('loc', $location);
                $xml->endElement();
                $count++;
                if ($count % self::FLUSH_EVERY === 0) {
                    $xml->flush();
                }
            }
            $xml->endElement();
            $xml->endDocument();
            $xml->flush();
        });

        return $count;
    }

    /**
     * @param string $fileName
     * @param Closure(string): void $fill
     */
    private function replaceFile(string $fileName, Closure $fill): void
    {
        $directory = $this->paths->getPublicDirectory();
        if (!is_dir($directory) || !is_writable($directory)) {
            throw new RuntimeException("$directory is not writable");
        }

        $tempPath = "$directory/.$fileName." . getmypid() . '.tmp';
        try {
            $fill($tempPath);
            if (!rename($tempPath, "$directory/$fileName")) {
                throw new RuntimeException("cannot move $tempPath to $fileName");
            }
        } catch (Throwable $exception) {
            if (is_file($tempPath)) {
                unlink($tempPath);
            }

            throw $exception;
        }
    }
}
