<?php

declare(strict_types=1);

namespace Tests\Ship\Http;

use App\Ship\Http\ExceptionHandler;
use App\Ship\Http\NotFoundException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\ServiceTestCase;

final class ExceptionHandlerTest extends ServiceTestCase
{
    private string|false $savedDebug = false;
    private string|false $savedErrorLog = false;
    private string $logFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedDebug = getenv('APP_DEBUG');
        $this->logFile = sys_get_temp_dir() . '/blogy_handler_' . getmypid() . '_' . bin2hex(random_bytes(3)) . '.log';
        putenv('APP_DEBUG=0');
    }

    protected function tearDown(): void
    {
        if ($this->savedErrorLog !== false) {
            ini_set('error_log', $this->savedErrorLog);
        }
        putenv($this->savedDebug === false ? 'APP_DEBUG' : "APP_DEBUG=$this->savedDebug");
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }
        parent::tearDown();
    }

    #[Test]
    public function it_turns_not_found_into_the_404_page_in_the_layout(): void
    {
        $response = $this->handler()->toResponse(new NotFoundException());

        $this->assertSame(404, $response->status);
        $this->assertStringStartsWith('text/html', $response->headers['Content-Type']);
        $this->assertStringContainsString('Page not found', $response->body);
        $this->assertStringContainsString('<header', $response->body);
    }

    #[Test]
    public function it_never_shows_the_not_found_message_even_in_debug_mode(): void
    {
        putenv('APP_DEBUG=1');

        $response = $this->handler()->toResponse(new NotFoundException('secret-record-detail'));

        $this->assertSame(404, $response->status);
        $this->assertStringNotContainsString('secret-record-detail', $response->body);
    }

    #[Test]
    public function it_logs_nothing_for_not_found(): void
    {
        $this->redirectErrorLog();

        $this->handler()->toResponse(new NotFoundException('quiet'));

        $this->assertStringNotContainsString('quiet', $this->logged());
    }

    #[Test]
    public function it_turns_any_other_throwable_into_the_500_page(): void
    {
        $this->redirectErrorLog();

        $response = $this->handler()->toResponse(new RuntimeException('secret-detail'));

        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('Server error', $response->body);
        $this->assertStringContainsString('<header', $response->body);
    }

    #[Test]
    public function it_logs_the_other_throwable(): void
    {
        $this->redirectErrorLog();

        $this->handler()->toResponse(new RuntimeException('logged-detail'));

        $this->assertStringContainsString('logged-detail', $this->logged());
    }

    #[Test]
    public function it_hides_the_message_of_a_server_error_without_debug(): void
    {
        $this->redirectErrorLog();

        $response = $this->handler()->toResponse(new RuntimeException('secret-detail'));

        $this->assertStringNotContainsString('secret-detail', $response->body);
    }

    #[Test]
    public function it_shows_the_escaped_message_but_no_trace_with_debug(): void
    {
        $this->redirectErrorLog();

        putenv('APP_DEBUG=1');

        $response = $this->handler()->toResponse(new RuntimeException('bad <i>thing</i>'));

        $this->assertSame(500, $response->status);
        $this->assertStringContainsString('bad &lt;i&gt;thing&lt;/i&gt;', $response->body);
        $this->assertStringNotContainsString('Stack trace', $response->body);
        $this->assertStringNotContainsString('#0 /', $response->body);
    }

    private function handler(): ExceptionHandler
    {
        return $this->newContainer()->get(ExceptionHandler::class);
    }

    private function redirectErrorLog(): void
    {
        $this->savedErrorLog = (string)ini_set('error_log', $this->logFile);
    }

    private function logged(): string
    {
        return is_file($this->logFile) ? (string)file_get_contents($this->logFile) : '';
    }
}
