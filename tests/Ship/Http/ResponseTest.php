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
    public function it_builds_an_html_response_with_the_content_type(): void
    {
        $response = Response::html(404, '<p>x</p>');

        $this->assertSame(404, $response->status);
        $this->assertSame('<p>x</p>', $response->body);
        $this->assertSame('text/html; charset=utf-8', $response->headers['Content-Type']);
    }

    #[Test]
    public function it_keeps_extra_headers_next_to_the_html_content_type(): void
    {
        $response = Response::html(405, 'x', ['Allow' => 'GET, HEAD']);

        $this->assertSame('GET, HEAD', $response->headers['Allow']);
        $this->assertSame('text/html; charset=utf-8', $response->headers['Content-Type']);
    }
}
