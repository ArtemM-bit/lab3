<?php

declare(strict_types=1);

use App\Controller\ProductController;
use App\Controller\OrderController;
use App\Database;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Repository\ProductRepository;
use App\Repository\OrderRepository;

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
    $database = new Database($config['dsn']);
    $repository = new ProductRepository($database);
    $products = new ProductController($repository);
    $orders = new OrderController(new OrderRepository($database, $repository));
    $router = new Router();
    $router->get('/api/products', [$products, 'index']);
    $router->get('/api/products/{id}', [$products, 'show']);
    $router->post('/api/orders', [$orders, 'store']);
    $response = $router->dispatch($request);
} catch (Throwable $error) {
    error_log((string) $error);
    $response = Response::json(['error' => 'Внутрішня помилка сервера'], 500);
}

$response->send($request->origin, $config['cors_origin']);
