<?php

declare(strict_types=1);

use App\Database;
use App\Repository\ProductRepository;

require dirname(__DIR__) . '/vendor/autoload.php';

try {
    $config = require dirname(__DIR__) . '/config.php';
    $database = new Database($config['dsn']);
    $database->connection()->exec(file_get_contents(dirname(__DIR__) . '/db/schema.sql'));
    $seed = json_decode(file_get_contents(dirname(__DIR__) . '/db/seed.json'), true, flags: JSON_THROW_ON_ERROR);
    $products = new ProductRepository($database);
    $products->seed($seed);
    fwrite(STDOUT, 'База готова. Товарів: ' . count($products->all()) . PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, 'Не вдалося підготувати базу: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
