<?php

declare(strict_types=1);

use App\Controller\ProductController;
use App\Database;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Repository\ProductRepository;

// Let the development server serve only the catalog's public image files.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (PHP_SAPI === 'cli-server'
    && in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
    && preg_match('#^/images/products/[a-z0-9-]+\.jpg$#D', $path)
    && is_file(__DIR__ . $path)
) {
    return false;
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
require dirname(__DIR__) . '/vendor/autoload.php';
$config = require dirname(__DIR__) . '/config.php';
$request = Request::fromGlobals();

try {
    $products = new ProductController(new ProductRepository(new Database($config['dsn'])));
    $router = new Router();
    $router->get('/api/products', [$products, 'index']);
    $router->get('/api/products/{id}', [$products, 'show']);
    $response = $router->dispatch($request);
} catch (Throwable $error) {
    error_log((string) $error);
    $response = Response::json(['error' => 'Внутрішня помилка сервера'], 500);
}

$response->send($request->origin, $config['cors_origin']);
