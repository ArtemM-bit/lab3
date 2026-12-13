<?php

declare(strict_types=1);

namespace App\Http;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    private function add(string $method, string $path, callable $handler): void
    {
        $this->routes[] = [
            'method' => $method,
            'pattern' => '#^' . str_replace('\{id\}', '([^/]+)', preg_quote($path, '#')) . '$#D',
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        if ($request->method === 'OPTIONS' && str_starts_with($request->path, '/api/')) {
            return Response::noContent();
        }

        $allowed = [];
        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $request->path, $matches)) {
                continue;
            }

            $allowed[] = $route['method'];
            if ($request->method !== $route['method']) {
                continue;
            }

            array_shift($matches);
            return ($route['handler'])($request, ...$matches);
        }

        return $allowed === []
            ? Response::json(['error' => 'Маршрут не знайдено'], 404)
            : Response::json(['error' => 'Метод не дозволено'], 405, [
                'Allow' => implode(', ', [...array_unique($allowed), 'OPTIONS']),
            ]);
    }
}
