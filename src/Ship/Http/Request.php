<?php

declare(strict_types=1);

namespace App\Ship\Http;

final readonly class Request
{
    /**
     * @param array<array-key, mixed> $query
     * @param string $method
     * @param string $uri
     * @param ?string $slug
     */
    public function __construct(
        private array $query,
        private string $method,
        private string $uri,
        private ?string $slug = null,
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? null;
        $uri = $_SERVER['REQUEST_URI'] ?? null;

        return new self(
            $_GET,
            is_string($method) ? strtoupper($method) : 'GET',
            is_string($uri) ? $uri : '/',
        );
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function isHead(): bool
    {
        return $this->method === 'HEAD';
    }

    public function getPath(): string
    {
        $path = parse_url($this->uri, PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }

    public function withSlug(string $slug): self
    {
        return new self($this->query, $this->method, $this->uri, $slug);
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function getRequiredSlug(): string
    {
        return $this->slug ?? throw new NotFoundException();
    }

    public function getString(string $name): ?string
    {
        $raw = $this->query[$name] ?? null;

        return is_string($raw) ? $raw : null;
    }

    public function getPositiveInt(string $name): ?int
    {
        $value = $this->parseDigits($name);

        return $value >= 1 ? $value : null;
    }

    public function getPageNumber(string $name = 'page'): int
    {
        $value = $this->parseDigits($name);

        return $value >= 1 ? $value : 1;
    }

    private function parseDigits(string $name): int
    {
        $raw = $this->query[$name] ?? null;
        // Matches a plain run of digits: "007" -> match, "-1", "1.5" and "1\n" -> no match.
        if (!is_string($raw) || preg_match('/^[0-9]+\z/', $raw) !== 1) {
            return 0;
        }

        $digits = ltrim($raw, '0');
        $maxDigits = (string)PHP_INT_MAX;
        if (strlen($digits) < strlen($maxDigits)) {
            return (int)$digits;
        }

        $isWithinIntRange = strlen($digits) === strlen($maxDigits) && strcmp($digits, $maxDigits) <= 0;

        return $isWithinIntRange ? (int)$digits : PHP_INT_MAX;
    }
}
