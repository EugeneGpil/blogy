<?php

declare(strict_types=1);

namespace Tests\Ship\Database;

use App\Ship\Database\SchemaScript;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class SchemaScriptTest extends ServiceTestCase
{
    #[Test]
    public function it_splits_statements_on_semicolons_and_trims_them(): void
    {
        $sql = "CREATE TABLE a (id INT);\n\n  CREATE TABLE b (id INT)  ;\n";

        $this->assertSame(['CREATE TABLE a (id INT)', 'CREATE TABLE b (id INT)'], $this->getService(SchemaScript::class)->splitStatements($sql));
    }

    #[Test]
    public function it_drops_empty_parts(): void
    {
        $this->assertSame(['SELECT 1', 'SELECT 2'], $this->getService(SchemaScript::class)->splitStatements(";; SELECT 1 ;\n;\n SELECT 2;;  \n"));
    }

    #[Test]
    public function it_returns_no_statements_for_empty_or_blank_input(): void
    {
        $script = $this->getService(SchemaScript::class);

        $this->assertSame([], $script->splitStatements(''));
        $this->assertSame([], $script->splitStatements(" \n\t;\n"));
    }

    #[Test]
    public function it_keeps_a_last_statement_without_a_trailing_semicolon(): void
    {
        $this->assertSame(['SELECT 1'], $this->getService(SchemaScript::class)->splitStatements('SELECT 1'));
    }

    #[Test]
    public function it_drops_a_trailing_comment_after_the_last_statement(): void
    {
        $this->assertSame(['SELECT 1'], $this->getService(SchemaScript::class)->splitStatements("SELECT 1;\n-- done\n"));
    }

    #[Test]
    public function it_drops_a_leading_comment_that_has_no_statement_after_it(): void
    {
        $this->assertSame(['SELECT 2'], $this->getService(SchemaScript::class)->splitStatements("-- header;\nSELECT 2"));
    }

    #[Test]
    public function it_keeps_a_comment_that_sits_inside_a_statement(): void
    {
        $this->assertSame(["-- why\nSELECT 3"], $this->getService(SchemaScript::class)->splitStatements("-- why\nSELECT 3;"));
    }

    #[Test]
    public function it_returns_a_list_with_sequential_keys(): void
    {
        $this->assertSame([0, 1], array_keys($this->getService(SchemaScript::class)->splitStatements(";SELECT 1;;SELECT 2;")));
    }

    #[Test]
    public function it_splits_the_real_up_and_down_files_without_losing_a_quote(): void
    {
        $directory = $this->getPaths()->getMigrationsDirectory();
        $script = $this->getService(SchemaScript::class);

        foreach (glob("$directory/*.sql") ?: [] as $file) {
            $statements = $script->splitStatements((string)file_get_contents($file));

            $this->assertNotEmpty($statements, basename($file) . ' must hold statements');
            foreach ($statements as $statement) {
                $this->assertSame(0, substr_count($statement, "'") % 2, basename($file) . ' has an odd number of single quotes in: ' . $statement);
                $this->assertSame(0, substr_count($statement, '`') % 2, basename($file) . ' has an odd number of backticks in: ' . $statement);
            }
        }
    }

    #[Test]
    public function it_splits_the_first_real_migration_into_five_create_and_five_drop_statements(): void
    {
        $directory = $this->getPaths()->getMigrationsDirectory();
        $script = $this->getService(SchemaScript::class);

        $up = $script->splitStatements((string)file_get_contents("$directory/0001_create_tables.sql"));
        $down = $script->splitStatements((string)file_get_contents("$directory/0001_create_tables.down.sql"));

        $this->assertCount(5, $up);
        $this->assertCount(5, $down);
        foreach ($up as $statement) {
            // Matches a create statement: "CREATE TABLE IF NOT EXISTS articles (...)" -> match
            $this->assertMatchesRegularExpression('/^CREATE TABLE IF NOT EXISTS /i', $statement);
        }
        foreach ($down as $statement) {
            // Matches a drop statement: "DROP TABLE IF EXISTS articles" -> match
            $this->assertMatchesRegularExpression('/^DROP TABLE IF EXISTS /i', $statement);
        }
    }
}
