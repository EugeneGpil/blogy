<?php

declare(strict_types=1);

namespace Tests\Ship;

use App\Ship\Paths;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class PathsTest extends ServiceTestCase
{
    #[Test]
    public function it_joins_a_relative_path_to_the_root(): void
    {
        $paths = $this->makePaths();

        $this->assertSame('/app/config/paths.php', $paths->resolvePath('config/paths.php'));
    }

    #[Test]
    public function it_resolves_the_migrations_folder_against_the_root(): void
    {
        $paths = $this->makePaths();

        $this->assertSame('/app/database/migrations', $paths->getMigrationsDirectory());
    }

    #[Test]
    public function it_returns_the_root_it_was_given(): void
    {
        $this->assertSame('/app', ($this->makePaths())->getRoot());
    }

    #[Test]
    public function it_resolves_the_templates_folder_against_the_root(): void
    {
        $this->assertSame('/app/templates', $this->makePaths()->getTemplatesDirectory());
    }

    #[Test]
    public function it_resolves_the_compile_folder_against_the_root(): void
    {
        $this->assertSame('/app/var/smarty/compile', $this->makePaths()->getCompileDirectory());
    }

    #[Test]
    public function it_resolves_the_uploads_folder_against_the_root(): void
    {
        $this->assertSame('/app/public/uploads', $this->makePaths()->getUploadsDirectory());
    }

    #[Test]
    public function it_resolves_the_css_file_against_the_root(): void
    {
        $this->assertSame('/app/public/css/app.css', $this->makePaths()->getCssFile());
    }

    #[Test]
    public function it_resolves_the_real_templates_folder_to_an_existing_directory(): void
    {
        $this->assertDirectoryExists($this->getService(Paths::class)->getTemplatesDirectory());
    }

    #[Test]
    public function it_gives_absolute_directories_without_parent_segments(): void
    {
        $paths = $this->getService(Paths::class);

        foreach ([$paths->getTemplatesDirectory(), $paths->getCompileDirectory(), $paths->getMigrationsDirectory()] as $directory) {
            $this->assertStringStartsWith('/', $directory);
            $this->assertStringNotContainsString('..', $directory);
        }
    }

    #[Test]
    public function it_resolves_the_real_migrations_folder_to_an_existing_directory(): void
    {
        $this->assertDirectoryExists($this->getService(Paths::class)->getMigrationsDirectory());
    }

    private function makePaths(): Paths
    {
        return new Paths(
            root: '/app',
            migrationsFolder: 'database/migrations',
            templatesFolder: 'templates',
            compileFolder: 'var/smarty/compile',
            uploadsFolder: 'public/uploads',
            publicFolder: 'public',
            cssFile: 'public/css/app.css',
        );
    }
}
