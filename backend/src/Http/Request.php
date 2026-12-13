<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Request
{
    public function __construct(
        public string $method,
        public string $path,
        public array $query,
        public string $origin,
        public string $body = '',
        public string $contentType = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'),
            $_GET,
            $_SERVER['HTTP_ORIGIN'] ?? '',
            file_get_contents('php://input') ?: '',
            $_SERVER['CONTENT_TYPE'] ?? '',
        );
    }
}
