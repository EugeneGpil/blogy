<?php

declare(strict_types=1);

namespace Tests\Ship\Http;

use App\Ship\Http\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    #[Test]
    public function it_builds_a_plain_text_response_with_the_content_type(): void
    {
        $response = Response::text(200, 'hello');

        $this->assertSame(200, $response->status);
        $this->assertSame('hello', $response->body);
        $this->assertSame('text/plain; charset=utf-8', $response->headers['Content-Type']);
    }

    #[Test]
    public function it_keeps_extra_headers_next_to_the_content_type(): void
    {
        $response = Response::text(201, 'x', ['X-Test' => 'yes']);

        $this->assertSame('yes', $response->headers['X-Test']);
        $this->assertSame('text/plain; charset=utf-8', $response->headers['Content-Type']);
    }

    #[Test]
    public function it_builds_a_404_not_found(): void
    {
        $response = Response::notFound();

        $this->assertSame(404, $response->status);
        $this->assertSame('Not Found', $response->body);
    }

    #[Test]
    public function it_builds_a_405_with_the_allow_header(): void
    {
        $response = Response::methodNotAllowed();

        $this->assertSame(405, $response->status);
        $this->assertSame('Method Not Allowed', $response->body);
        $this->assertSame('GET, HEAD', $response->headers['Allow']);
    }
}
