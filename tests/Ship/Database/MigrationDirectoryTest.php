<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Database\MigrationDirectory;
use App\Ship\Database\MigrationFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\ServiceTestCase;

final class MigrationDirectoryTest extends ServiceTestCase
{
    private string $path = '';

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/blogy_migrations_' . getmypid() . '_' . bin2hex(random_bytes(3));
        mkdir($this->path);
    }

    protected function tearDown(): void
    {
        foreach (glob("$this->path/{,.}*", GLOB_BRACE) ?: [] as $entry) {
            if (is_dir($entry) && !in_array(basename($entry), ['.', '..'], true)) {
                rmdir($entry);
            }
            if (is_file($entry)) {
                unlink($entry);
            }
        }
        rmdir($this->path);
    }

    #[Test]
    public function it_pairs_an_up_file_with_its_down_file_into_one_migration(): void
    {
        $this->put('0001_create_a.sql', 'CREATE TABLE a (id INT)');
        $this->put('0001_create_a.down.sql', 'DROP TABLE a');

        $files = $this->load();

        $this->assertCount(1, $files);
        $this->assertInstanceOf(MigrationFile::class, $files[0]);
        $this->assertSame('0001_create_a.sql', $files[0]->name);
        $this->assertSame('CREATE TABLE a (id INT)', trim($files[0]->upSql));
        $this->assertSame('DROP TABLE a', trim($files[0]->downSql));
    }

    #[Test]
    public function it_sorts_by_name_whatever_the_creation_order(): void
    {
        $this->putPair('0010_j');
        $this->putPair('0002_b');
        $this->putPair('0001_a');

        $names = array_map(static fn(MigrationFile $file): string => $file->name, $this->load());

        $this->assertSame(['0001_a.sql', '0002_b.sql', '0010_j.sql'], $names);
    }

    #[Test]
    public function it_returns_a_list_with_sequential_keys(): void
    {
        $this->putPair('0002_b');
        $this->putPair('0001_a');

        $this->assertSame([0, 1], array_keys($this->load()));
    }

    #[Test]
    public function it_returns_only_up_files_as_up_entries(): void
    {
        $this->putPair('0001_a');

        $names = array_map(static fn(MigrationFile $file): string => $file->name, $this->load());

        $this->assertSame(['0001_a.sql'], $names);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function ignoredNames(): array
    {
        return [
            'short number' => ['1_a.sql'],
            'upper case' => ['0001_A.sql'],
            'dash' => ['0001-a.sql'],
            'text file' => ['notes.txt'],
            'gitkeep' => ['.gitkeep'],
            'no extension' => ['0001_a'],
            'five digits' => ['00001_a.sql'],
            'double extension' => ['0001_a.sql.bak'],
            'no name part' => ['0001_.sql'],
            'upper case extension' => ['0001_a.SQL'],
            'leading junk' => ['x0001_a.sql'],
            'backup of a down file' => ['0001_a.down.sql.bak'],
        ];
    }

    #[Test]
    #[DataProvider('ignoredNames')]
    public function it_ignores_files_that_do_not_match_the_naming_rule(string $name): void
    {
        $this->putPair('0001_real');
        $this->put($name, 'CREATE TABLE ignored (id INT)');

        $names = array_map(static fn(MigrationFile $file): string => $file->name, $this->load());

        $this->assertSame(['0001_real.sql'], $names);
    }

    #[Test]
    public function it_ignores_a_subdirectory_with_a_matching_name(): void
    {
        $this->putPair('0001_real');
        mkdir("$this->path/0002_dir.sql");

        $names = array_map(static fn(MigrationFile $file): string => $file->name, $this->load());
        rmdir("$this->path/0002_dir.sql");

        $this->assertSame(['0001_real.sql'], $names);
    }

    #[Test]
    public function it_fails_for_a_missing_directory(): void
    {
        $missing = "$this->path/nope";

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("cannot read $missing");

        $this->directoryAt($missing)->loadAll();
    }

    #[Test]
    public function it_fails_for_an_empty_directory(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("no migration files in $this->path");

        $this->load();
    }

    #[Test]
    public function it_fails_for_a_directory_with_only_non_matching_files(): void
    {
        $this->put('notes.txt', 'x');
        $this->put('.gitkeep', '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("no migration files in $this->path");

        $this->load();
    }

    #[Test]
    public function it_fails_for_an_up_file_without_a_down_file(): void
    {
        $this->put('0001_a.sql', 'CREATE TABLE a (id INT)');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('migration 0001_a.sql has no down file');

        $this->load();
    }

    #[Test]
    public function it_fails_for_a_down_file_without_an_up_file(): void
    {
        $this->putPair('0001_a');
        $this->put('0002_b.down.sql', 'DROP TABLE b');

        try {
            $this->load();
            throw new \LogicException('expected a RuntimeException: an orphan down file must be reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0002_b', $e->getMessage());
        }
    }

    #[Test]
    public function it_fails_for_a_down_file_with_no_statements(): void
    {
        $this->put('0001_a.sql', 'CREATE TABLE a (id INT)');
        $this->put('0001_a.down.sql', " \n;\n");

        try {
            $this->load();
            throw new \LogicException('expected a RuntimeException: an empty down file must be reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0001_a', $e->getMessage());
        }
    }

    #[Test]
    public function it_fails_for_an_up_file_with_no_statements(): void
    {
        $this->put('0001_a.sql', " \n;\n");
        $this->put('0001_a.down.sql', 'DROP TABLE a');

        try {
            $this->load();
            throw new \LogicException('expected a RuntimeException: an empty up file must be reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0001_a', $e->getMessage());
        }
    }

    #[Test]
    public function it_fails_for_a_comment_only_up_file(): void
    {
        $this->put('0001_a.sql', "-- nothing here\n");
        $this->put('0001_a.down.sql', 'DROP TABLE a');

        $this->expectException(RuntimeException::class);

        $this->load();
    }

    #[Test]
    public function it_fails_for_a_comment_only_down_file(): void
    {
        $this->put('0001_a.sql', 'CREATE TABLE a (id INT)');
        $this->put('0001_a.down.sql', "-- nothing here\n");

        $this->expectException(RuntimeException::class);

        $this->load();
    }

    #[Test]
    public function it_fails_for_two_files_with_the_same_number(): void
    {
        $this->putPair('0001_a');
        $this->putPair('0001_b');

        try {
            $this->load();
            throw new \LogicException('expected a RuntimeException: a duplicate number must be reported');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0001', $e->getMessage());
        }
    }

    #[Test]
    public function it_accepts_a_gap_in_the_numbers(): void
    {
        $this->putPair('0001_a');
        $this->putPair('0005_e');

        $this->assertCount(2, $this->load());
    }

    #[Test]
    public function it_loads_the_real_migrations_folder_with_the_first_migration_first(): void
    {
        $files = $this->getService(MigrationDirectory::class)->loadAll();

        $this->assertNotEmpty($files);
        $this->assertSame('0001_create_tables.sql', $files[0]->name);
        $this->assertNotSame('', trim($files[0]->downSql));
    }

    /**
     * @return list<MigrationFile>
     */
    private function load(): array
    {
        return $this->directoryAt($this->path)->loadAll();
    }

    private function directoryAt(string $path): MigrationDirectory
    {
        $container = $this->newContainer();
        $this->bindMigrationsDirectory($container, $path);

        return $container->get(MigrationDirectory::class);
    }

    private function putPair(string $base): void
    {
        $this->put("$base.sql", 'CREATE TABLE ' . substr($base, 5) . ' (id INT)');
        $this->put("$base.down.sql", 'DROP TABLE ' . substr($base, 5));
    }

    private function put(string $name, string $content): void
    {
        file_put_contents("$this->path/$name", $content);
    }
}
