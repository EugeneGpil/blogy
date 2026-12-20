<?php

declare(strict_types=1);

namespace Tests\Action;

use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Seo\SitemapTestCase;

final class GenerateSitemapActionTest extends SitemapTestCase
{
    #[Test]
    public function it_reports_the_urls_and_the_child_files_it_wrote(): void
    {
        $this->seedTwoCategoriesAndTwoArticles();

        $report = $this->runGenerateAction();

        $this->assertSame(5, $report->urlCount);
        $this->assertSame(2, $report->childFileCount);
        $this->assertSame(0, $report->staleFileCount);
    }

    #[Test]
    public function it_writes_the_children_the_index_and_robots(): void
    {
        $this->seedTwoCategoriesAndTwoArticles();

        $this->runGenerateAction();

        $this->assertSame(
            ['robots.txt', 'sitemap-articles-1.xml', 'sitemap-categories-1.xml', 'sitemap.xml'],
            $this->listPublicFiles(),
        );
        $this->assertSame(
            [self::BASE . '/sitemap-categories-1.xml', self::BASE . '/sitemap-articles-1.xml'],
            $this->readLocations('sitemap.xml'),
        );
        $this->assertSame(
            "User-agent: *\nDisallow:\n\nSitemap: " . self::BASE . "/sitemap.xml\n",
            $this->readPublicFile('robots.txt'),
        );
    }

    #[Test]
    public function it_lists_only_the_home_page_in_the_index_of_an_empty_blog(): void
    {
        $report = $this->runGenerateAction();

        $this->assertSame(1, $report->urlCount);
        $this->assertSame(1, $report->childFileCount);
        $this->assertSame([self::BASE . '/sitemap-categories-1.xml'], $this->readLocations('sitemap.xml'));
    }

    #[Test]
    public function it_removes_a_leftover_child_file_after_the_blog_shrinks(): void
    {
        $this->seedTwoCategoriesAndTwoArticles();
        file_put_contents($this->publicDirectory() . '/sitemap-articles-2.xml', 'old');

        $report = $this->runGenerateAction();

        $this->assertSame(1, $report->staleFileCount);
        $this->assertFileDoesNotExist($this->publicDirectory() . '/sitemap-articles-2.xml');
        $this->assertSame(2, $report->childFileCount);
    }

    #[Test]
    public function it_removes_the_article_files_when_every_article_is_gone(): void
    {
        $this->insertArticleWithId(1);
        $this->runGenerateAction();
        $this->pdo()->exec('DELETE FROM articles');

        $report = $this->runGenerateAction();

        $this->assertSame(1, $report->staleFileCount);
        $this->assertFileDoesNotExist($this->publicDirectory() . '/sitemap-articles-1.xml');
        $this->assertSame([self::BASE . '/sitemap-categories-1.xml'], $this->readLocations('sitemap.xml'));
    }

    #[Test]
    public function it_lists_every_child_file_in_the_index_when_the_files_roll_over(): void
    {
        foreach (range(1, 7) as $id) {
            $this->insertArticleWithId($id);
        }

        $report = $this->runGenerateAction(urlsPerFile: 3);

        $this->assertSame(4, $report->childFileCount);
        $this->assertSame(
            [
                self::BASE . '/sitemap-categories-1.xml',
                self::BASE . '/sitemap-articles-1.xml',
                self::BASE . '/sitemap-articles-2.xml',
                self::BASE . '/sitemap-articles-3.xml',
            ],
            $this->readLocations('sitemap.xml'),
        );
    }

    #[Test]
    public function it_writes_identical_bytes_when_run_twice(): void
    {
        $this->seedTwoCategoriesAndTwoArticles();
        $this->runGenerateAction();
        $first = $this->readEveryPublicFile();

        $this->runGenerateAction();

        $this->assertSame($first, $this->readEveryPublicFile());
    }

    #[Test]
    public function it_writes_nothing_at_all_when_app_url_is_missing(): void
    {
        $this->seedTwoCategoriesAndTwoArticles();
        putenv('APP_URL');

        try {
            $this->runGenerateAction();
            $this->fail('a missing APP_URL must fail');
        } catch (RuntimeException) {
        }

        $this->assertSame([], $this->listPublicFiles());
    }

    private function seedTwoCategoriesAndTwoArticles(): void
    {
        $this->insertCategory('A', 'a');
        $this->insertCategory('B', 'b');
        $this->insertArticleWithId(1);
        $this->insertArticleWithId(2);
    }

    /**
     * @return array<string, string>
     */
    private function readEveryPublicFile(): array
    {
        $contents = [];
        foreach ($this->listPublicFiles() as $name) {
            $contents[$name] = $this->readPublicFile($name);
        }

        return $contents;
    }
}
