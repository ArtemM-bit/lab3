<?php

declare(strict_types=1);

namespace App\Http;

final class Router
{
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->routes[] = [
            'pattern' => '#^' . str_replace('\{id\}', '([^/]+)', preg_quote($path, '#')) . '$#D',
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        if ($request->method === 'OPTIONS' && str_starts_with($request->path, '/api/')) {
            return Response::noContent();
        }

        foreach ($this->routes as $route) {
            if (!preg_match($route['pattern'], $request->path, $matches)) {
                continue;
            }

            if ($request->method !== 'GET') {
                return Response::json(['error' => 'Метод не дозволено'], 405, ['Allow' => 'GET, OPTIONS']);
            }

            array_shift($matches);
            return ($route['handler'])($request, ...$matches);
        }

        return Response::json(['error' => 'Маршрут не знайдено'], 404);
    }
}
