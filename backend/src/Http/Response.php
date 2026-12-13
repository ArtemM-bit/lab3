<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Response
{
    private function __construct(
        private string $body,
        private int $status,
        private array $headers = [],
    ) {
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8', ...$headers],
        );
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    public function send(string $origin, string $corsOrigin): void
    {
        http_response_code($this->status);
        header('Vary: Origin');

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($origin !== '' && $origin === $corsOrigin) {
            header('Access-Control-Allow-Origin: ' . $corsOrigin);
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type');
        }

        echo $this->body;
    }
}
