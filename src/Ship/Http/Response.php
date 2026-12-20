<?php

declare(strict_types=1);

namespace App\Ship\Http;

final readonly class Response
{
    /**
     * @param int $status
     * @param string $body
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public string $body,
        public array $headers,
    ) {
    }

    /**
     * @param int $status
     * @param string $body
     * @param array<string, string> $headers
     * @return self
     */
    public static function text(int $status, string $body, array $headers = []): self
    {
        return new self($status, $body, ['Content-Type' => 'text/plain; charset=utf-8', ...$headers]);
    }

    public static function notFound(): self
    {
        return self::text(404, 'Not Found');
    }

    public static function methodNotAllowed(): self
    {
        return self::text(405, 'Method Not Allowed', ['Allow' => 'GET, HEAD']);
    }
}
