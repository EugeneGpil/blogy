<?php

declare(strict_types=1);

namespace Tests\Controller;

use App\Controller\HomeStubController;
use App\Ship\Http\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\ServiceTestCase;

final class HomeStubControllerTest extends ServiceTestCase
{
    #[Test]
    public function it_returns_the_home_page_as_html_in_the_layout(): void
    {
        $response = $this->getService(HomeStubController::class)->__invoke(new Request([], 'GET', '/'));

        $this->assertSame(200, $response->status);
        $this->assertStringStartsWith('text/html', $response->headers['Content-Type']);
        $this->assertStringContainsString('<header', $response->body);
        $this->assertStringContainsString('Blogy', $response->body);
    }
}
