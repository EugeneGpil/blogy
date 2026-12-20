<?php

declare(strict_types=1);

namespace Tests\Ship\Http;

use App\Ship\Http\ErrorPages;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\ServiceTestCase;

final class ErrorPagesTest extends ServiceTestCase
{
    private string|false $savedDebug = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedDebug = getenv('APP_DEBUG');
    }

    protected function tearDown(): void
    {
        putenv($this->savedDebug === false ? 'APP_DEBUG' : "APP_DEBUG=$this->savedDebug");
        parent::tearDown();
    }

    #[Test]
    public function it_builds_a_404_page_in_the_layout(): void
    {
        $response = $this->errorPages()->buildNotFound();

        $this->assertSame(404, $response->status);
        $this->assertStringStartsWith('text/html', $response->headers['Content-Type']);
        $this->assertStringContainsString('Page not found', $response->body);
        $this->assertStringContainsString('404', $response->body);
        $this->assertStringContainsString('<header', $response->body);
        $this->assertStringContainsString('<footer', $response->body);
        $this->assertStringContainsString('href="/"', $response->body);
        $this->assertStringContainsString('Back to the home page', $response->body);
    }

    #[Test]
    public function it_builds_a_405_page_with_the_allow_header(): void
    {
        $response = $this->errorPages()->buildMethodNotAllowed(['GET', 'HEAD']);

        $this->assertSame(405, $response->status);
        $this->assertSame('GET, HEAD', $response->headers['Allow']);
        $this->assertStringContainsString('Method not allowed', $response->body);
        $this->assertStringContainsString('<header', $response->body);
    }

    #[Test]
    public function it_joins_a_single_allowed_method_without_a_separator(): void
    {
        $this->assertSame('GET', $this->errorPages()->buildMethodNotAllowed(['GET'])->headers['Allow']);
    }

    #[Test]
    public function it_builds_a_500_page_without_the_message_when_debug_is_off(): void
    {
        putenv('APP_DEBUG=0');

        $response = $this->errorPages()->buildServerError(new RuntimeException('secret-detail'));

        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('Server error', $response->body);
        $this->assertStringContainsString('<header', $response->body);
        $this->assertStringNotContainsString('secret-detail', $response->body);
        $this->assertNoTrace($response->body);
    }

    #[Test]
    public function it_shows_the_escaped_message_but_no_trace_when_debug_is_on(): void
    {
        putenv('APP_DEBUG=1');

        $response = $this->errorPages()->buildServerError(new RuntimeException('bad <i>thing</i>'));

        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('bad &lt;i&gt;thing&lt;/i&gt;', $response->body);
        $this->assertStringNotContainsString('<i>thing</i>', $response->body);
        $this->assertNoTrace($response->body);
    }

    #[Test]
    public function it_never_leaks_the_file_of_the_exception(): void
    {
        putenv('APP_DEBUG=1');

        $exception = new RuntimeException('x');

        $response = $this->errorPages()->buildServerError($exception);

        $this->assertStringNotContainsString($exception->getFile(), $response->body);
        $this->assertStringNotContainsString(':' . $exception->getLine(), $response->body);
        $this->assertStringNotContainsString('line ' . $exception->getLine(), $response->body);
    }

    #[Test]
    public function it_falls_back_to_plain_text_when_the_error_template_cannot_be_rendered(): void
    {
        putenv('APP_DEBUG=0');
        $fixtures = dirname(__DIR__) . '/View/Fixture/templates';
        $compile = sys_get_temp_dir() . '/blogy_errpages_' . getmypid() . '_' . bin2hex(random_bytes(3));
        $container = $this->newContainerWithTemplates($fixtures, $compile);

        $response = $container->get(ErrorPages::class)->buildServerError(new RuntimeException('x'));

        $this->assertSame(500, $response->status);
        $this->assertSame('Server Error', $response->body);
        $this->assertSame('text/plain; charset=utf-8', $response->headers['Content-Type']);
        rmdir($compile);
    }

    #[Test]
    public function it_builds_a_405_page_with_an_empty_allow_header_for_no_methods(): void
    {
        $response = $this->errorPages()->buildMethodNotAllowed([]);

        $this->assertSame(405, $response->status);
        $this->assertSame('', $response->headers['Allow']);
    }

    #[Test]
    public function it_builds_a_500_page_with_an_empty_message_in_debug_mode(): void
    {
        putenv('APP_DEBUG=1');

        $response = $this->errorPages()->buildServerError(new RuntimeException(''));

        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('Server error', $response->body);
    }

    private function errorPages(): ErrorPages
    {
        return $this->newContainer()->get(ErrorPages::class);
    }

    private function assertNoTrace(string $body): void
    {
        $this->assertStringNotContainsString('Stack trace', $body);
        $this->assertStringNotContainsString('#0', $body);
    }
}
