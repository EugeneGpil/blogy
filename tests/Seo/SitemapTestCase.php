<?php

declare(strict_types=1);

namespace Tests\Seo;

use App\Action\GenerateSitemapAction;
use App\Models\SitemapReport;
use App\Repository\ArticleRepository;
use App\Repository\CategoryRepository;
use App\Seo\SitemapFileName;
use App\Seo\SitemapFiles;
use App\Seo\SitemapPaging;
use App\Seo\SitemapUrlBuilder;
use App\Ship\Container;
use App\Ship\Paths;
use App\Task\WriteArticleSitemapsTask;
use App\Task\WriteCategorySitemapsTask;
use Tests\Ship\Database\DatabaseTestCase;
use Tests\Support\TemporaryRoot;

abstract class SitemapTestCase extends DatabaseTestCase
{
    protected const string BASE = 'http://blogy.lc';

    private TemporaryRoot $temporaryRoot;
    private string|false $savedAppUrl = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateOk();
        $this->temporaryRoot = new TemporaryRoot();
        mkdir($this->publicDirectory());
        $this->savedAppUrl = getenv('APP_URL');
        putenv('APP_URL=' . self::BASE);
    }

    protected function tearDown(): void
    {
        putenv($this->savedAppUrl === false ? 'APP_URL' : "APP_URL=$this->savedAppUrl");
        $this->temporaryRoot->remove();
        parent::tearDown();
    }

    protected function publicDirectory(): string
    {
        return $this->temporaryRoot->getPath() . '/public';
    }

    protected function sitemapContainer(int $urlsPerFile = SitemapPaging::URLS_PER_FILE, int $readChunkSize = SitemapPaging::READ_CHUNK_SIZE): Container
    {
        $temporaryRoot = $this->temporaryRoot->getPath();
        $container = $this->container();
        $container->bind(Paths::class, static fn(): Paths => new Paths(
            root: $temporaryRoot,
            migrationsFolder: 'database/migrations',
            templatesFolder: 'templates',
            compileFolder: 'var/smarty/compile',
            uploadsFolder: 'public/uploads',
            publicFolder: 'public',
            cssFile: 'public/css/app.css',
        ));
        $container->bind(SitemapPaging::class, static fn(): SitemapPaging => new SitemapPaging($urlsPerFile));
        $container->bind(
            WriteCategorySitemapsTask::class,
            static fn(Container $container): WriteCategorySitemapsTask => new WriteCategorySitemapsTask(
                $container->get(CategoryRepository::class),
                $container->get(SitemapPaging::class),
                $container->get(SitemapUrlBuilder::class),
                $container->get(SitemapFileName::class),
                $container->get(SitemapFiles::class),
                $readChunkSize,
            ),
        );
        $container->bind(
            WriteArticleSitemapsTask::class,
            static fn(Container $container): WriteArticleSitemapsTask => new WriteArticleSitemapsTask(
                $container->get(ArticleRepository::class),
                $container->get(SitemapPaging::class),
                $container->get(SitemapUrlBuilder::class),
                $container->get(SitemapFileName::class),
                $container->get(SitemapFiles::class),
                $readChunkSize,
            ),
        );

        return $container;
    }

    protected function runGenerateAction(int $urlsPerFile = SitemapPaging::URLS_PER_FILE): SitemapReport
    {
        return $this->sitemapContainer($urlsPerFile)->get(GenerateSitemapAction::class)->run();
    }

    protected function insertArticleWithId(int $id): void
    {
        $this->pdo()
            ->prepare('INSERT INTO articles (id, title, slug, announce, content) VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, "Article $id", "article-$id", 'Announce', 'Content']);
    }

    protected function readPublicFile(string $name): string
    {
        return (string)file_get_contents($this->publicDirectory() . "/$name");
    }

    /**
     * @return list<string>
     */
    protected function listPublicFiles(): array
    {
        $names = array_values(array_diff(scandir($this->publicDirectory()) ?: [], ['.', '..']));
        sort($names);

        return $names;
    }

    /**
     * @param string $name
     * @return list<string>
     */
    protected function readLocations(string $name): array
    {
        $xml = simplexml_load_string($this->readPublicFile($name));
        $this->assertNotFalse($xml, "$name must be well-formed XML");
        $locations = [];
        foreach ($xml->children() as $item) {
            $locations[] = (string)$item->loc;
        }

        return $locations;
    }
}
