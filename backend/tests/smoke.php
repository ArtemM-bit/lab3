<?php

declare(strict_types=1);

// Each run owns a disposable database and its PHP servers. No development data is touched.
$root = dirname(__DIR__);
$directory = sys_get_temp_dir() . '/lab3-api-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
$servers = [];
$checks = 0;
$pdo = null;
$environment = [...getenv(), 'DB_DSN' => 'sqlite:' . $directory . '/catalog.sqlite', 'CORS_ORIGIN' => 'http://localhost:5173'];

function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
    fwrite(STDOUT, 'OK ' . $message . PHP_EOL);
}

function initialize(array $environment): void
{
    global $root;
    $process = proc_open([PHP_BINARY, 'bin/init-db.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start database initializer');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Database initialization failed: ' . $output);
    }
}

function request(string $base, string $path, string $method = 'GET', array $headers = [], ?string $body = null): array
{
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", $headers),
        'ignore_errors' => true,
        'timeout' => 2,
        'content' => $body ?? '',
    ]]);
    $body = @file_get_contents($base . $path, false, $context);
    if ($body === false) {
        throw new RuntimeException('HTTP request failed: ' . $path);
    }
    $lines = $http_response_header;
    preg_match('/^HTTP\/\S+ (\d+)/', $lines[0], $matches);
    $responseHeaders = [];
    foreach (array_slice($lines, 1) as $line) {
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $responseHeaders[strtolower($name)] = trim($value);
        }
    }
    return ['status' => (int) $matches[1], 'headers' => $responseHeaders, 'body' => $body];
}

function startServer(array $environment): string
{
    global $root, $directory, $servers;
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if ($socket === false) {
        throw new RuntimeException('Cannot reserve test port: ' . $error);
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $number = count($servers);
    $process = proc_open(
        [PHP_BINARY, '-S', $address, '-t', 'public', 'public/index.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $directory . '/server-' . $number . '.out', 'a'], 2 => ['file', $directory . '/server-' . $number . '.err', 'a']],
        $pipes,
        $root,
        $environment,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start PHP test server');
    }
    fclose($pipes[0]);
    $servers[] = $process;
    $base = 'http://' . $address;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        try {
            if (request($base, '/api/missing')['status'] === 404) {
                return $base;
            }
        } catch (RuntimeException) {
            // The child server may still be starting.
        }
        if (!proc_get_status($process)['running']) {
            break;
        }
        usleep(50_000);
    }
    throw new RuntimeException('PHP test server did not start: ' . file_get_contents($directory . '/server-' . $number . '.err'));
}

function jsonBody(array $response): mixed
{
    if (($response['headers']['content-type'] ?? '') !== 'application/json; charset=utf-8') {
        throw new RuntimeException('Response must be UTF-8 JSON');
    }
    return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
}

$exitCode = 0;
try {
    initialize($environment);
    $base = startServer($environment);
    $response = request($base, '/api/products');
    $products = jsonBody($response);
    $seed = json_decode(file_get_contents($root . '/db/seed.json'), true, flags: JSON_THROW_ON_ERROR);
    $expected = array_map(static function (array $product): array {
        unset($product['sort_order']);
        return $product;
    }, $seed);
    check($response['status'] === 200 && count($products) === 18 && $products === $expected, 'Catalog: 18 original products, JSON types, values and order');

    $coffee = request($base, '/api/products?' . http_build_query(['category' => 'Кава']));
    check($coffee['status'] === 200 && jsonBody($coffee) === array_values(array_filter($expected, static fn (array $p): bool => $p['category'] === 'Кава')), 'Category filter returns only coffee');
    $trimmed = request($base, '/api/products?' . http_build_query(['category' => ' Кава ']));
    check(jsonBody($trimmed) === jsonBody($coffee), 'Category trims surrounding spaces');
    foreach (['невідома', 'кава', "' OR '1'='1"] as $category) {
        $result = request($base, '/api/products?' . http_build_query(['category' => $category]));
        check($result['status'] === 200 && jsonBody($result) === [], 'Unknown, case-sensitive or SQL-like category returns an empty array: ' . $category);
    }
    foreach (['category=', 'category=%20%20', 'category%5B%5D=' . rawurlencode('Кава')] as $query) {
        $result = request($base, '/api/products?' . $query);
        check($result['status'] === 400 && jsonBody($result) === ['error' => 'Некоректний параметр category'], 'Invalid category returns 400: ' . $query);
    }

    $single = request($base, '/api/products/flat-white');
    check($single['status'] === 200 && jsonBody($single) === $expected[0], 'Single product preserves its string ID and numeric price');
    foreach (['missing-product', 'bad_id'] as $id) {
        $result = request($base, '/api/products/' . $id);
        check($result['status'] === 404 && jsonBody($result) === ['error' => 'Товар не знайдено'], 'Missing or invalid product returns 404: ' . $id);
    }
    $missing = request($base, '/api/missing', 'POST');
    check($missing['status'] === 404 && jsonBody($missing) === ['error' => 'Маршрут не знайдено'], 'Unknown route returns 404');
    foreach (['DELETE', 'POST'] as $method) {
        $result = request($base, '/api/products', $method);
        check($result['status'] === 405 && jsonBody($result) === ['error' => 'Метод не дозволено'] && $result['headers']['allow'] === 'GET, OPTIONS', 'Unsupported method returns 405 and Allow: ' . $method);
    }

    $origin = 'Origin: http://localhost:5173';
    foreach (['/api/products', '/api/products/missing'] as $path) {
        $result = request($base, $path, headers: [$origin]);
        check(($result['headers']['access-control-allow-origin'] ?? '') === 'http://localhost:5173' && ($result['headers']['vary'] ?? '') === 'Origin', 'CORS is present on success and errors: ' . $path);
    }
    foreach ([[], ['Origin: https://example.com']] as $headers) {
        $result = request($base, '/api/products', headers: $headers);
        check(!isset($result['headers']['access-control-allow-origin']), 'No CORS permission for absent or foreign Origin');
    }
    $preflight = request($base, '/api/products', 'OPTIONS', [$origin, 'Access-Control-Request-Method: GET']);
    check($preflight['status'] === 204 && $preflight['body'] === '' && $preflight['headers']['access-control-allow-methods'] === 'GET, POST, OPTIONS' && $preflight['headers']['access-control-allow-headers'] === 'Content-Type', 'OPTIONS returns 204, an empty body and CORS headers');
    $image = request($base, $products[0]['image']);
    check($image['status'] === 200 && str_starts_with($image['headers']['content-type'], 'image/jpeg') && str_starts_with($image['body'], "\xFF\xD8"), 'Catalog image is served as an actual JPEG');

    // Fixture writes are confined to this run's disposable database.
    $pdo = new PDO($environment['DB_DSN'], options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $orderPayload = [
        'customer' => ['name' => ' Олена ', 'phone' => '+380 (50) 123-45-67', 'email' => ' olena@example.com '],
        'items' => [
            ['productId' => 'flat-white', 'quantity' => 2, 'price' => 1],
            ['productId' => 'croissant', 'quantity' => 1, 'price' => 1],
        ],
        'total' => 1,
    ];
    $postOrder = static fn (mixed $payload): array => request(
        $base,
        '/api/orders',
        'POST',
        [$origin, 'Content-Type: application/json; charset=utf-8'],
        json_encode($payload, JSON_THROW_ON_ERROR),
    );
    $created = $postOrder($orderPayload);
    $confirmation = jsonBody($created);
    check($created['status'] === 201 && $confirmation === ['id' => 1, 'total' => 285], 'Order returns 201 with a database-calculated total, ignoring client prices');
    $stored = $pdo->query('SELECT * FROM orders WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    check($stored['customer_name'] === 'Олена' && $stored['phone'] === '+380501234567' && $stored['email'] === 'olena@example.com' && (int) $stored['total'] === 285 && str_ends_with($stored['created_at'], 'Z'), 'Order contacts are normalized and saved with a timestamp');
    $lines = $pdo->query('SELECT * FROM order_items WHERE order_id = 1 ORDER BY product_id')->fetchAll(PDO::FETCH_ASSOC);
    check(count($lines) === 2 && $lines[1]['product_name'] === 'Флет вайт' && (int) $lines[1]['unit_price'] === 95 && (int) $lines[1]['quantity'] === 2, 'All order lines preserve product names, prices and quantities');
    check($created['headers']['access-control-allow-origin'] === 'http://localhost:5173', 'Order creation includes CORS headers');

    $invalidOrders = [
        ['customer' => [], 'items' => []],
        [...$orderPayload, 'customer' => ['name' => 'Я', 'phone' => '123', 'email' => 'invalid']],
        [...$orderPayload, 'items' => []],
        [...$orderPayload, 'items' => [$orderPayload['items'][0], $orderPayload['items'][0]]],
        [...$orderPayload, 'items' => [['productId' => 'missing-product', 'quantity' => 1]]],
        [...$orderPayload, 'items' => array_fill(0, 101, $orderPayload['items'][0])],
    ];
    foreach ([0, -1, 100, 1.5, '2', true] as $quantity) {
        $invalidOrders[] = [...$orderPayload, 'items' => [['productId' => 'flat-white', 'quantity' => $quantity]]];
    }
    foreach ($invalidOrders as $index => $invalid) {
        $result = $postOrder($invalid);
        $error = jsonBody($result);
        check($result['status'] === 422 && $error['error'] === 'Перевір дані замовлення' && !empty($error['errors']), 'Invalid order returns field errors: case ' . $index);
    }
    check((int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 1 && (int) $pdo->query('SELECT COUNT(*) FROM order_items')->fetchColumn() === 2, 'Invalid orders create no database records');
    foreach (['{broken', '[]', 'null'] as $body) {
        $result = request($base, '/api/orders', 'POST', ['Content-Type: application/json'], $body);
        check($result['status'] === 400 && jsonBody($result) === ['error' => 'Некоректний JSON'], 'Malformed or non-object JSON returns 400: ' . $body);
    }
    $unsupported = request($base, '/api/orders', 'POST', ['Content-Type: text/plain'], '{}');
    check($unsupported['status'] === 415 && jsonBody($unsupported) === ['error' => 'Очікується application/json'], 'Non-JSON content type returns 415');
    $wrongMethod = request($base, '/api/orders');
    check($wrongMethod['status'] === 405 && $wrongMethod['headers']['allow'] === 'POST, OPTIONS', 'Order route exposes only POST and OPTIONS');
    $orderPreflight = request($base, '/api/orders', 'OPTIONS', [$origin, 'Access-Control-Request-Method: POST', 'Access-Control-Request-Headers: Content-Type']);
    check($orderPreflight['status'] === 204 && $orderPreflight['body'] === '' && $orderPreflight['headers']['access-control-allow-methods'] === 'GET, POST, OPTIONS', 'JSON order preflight allows POST');

    $pdo->exec("CREATE TRIGGER test_order_failure BEFORE INSERT ON order_items WHEN NEW.product_id = 'croissant' BEGIN SELECT RAISE(ABORT, 'fixture failure'); END;");
    $failed = $postOrder($orderPayload);
    check($failed['status'] === 500 && jsonBody($failed) === ['error' => 'Внутрішня помилка сервера'], 'Order storage failures return a generic 500');
    check((int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 1 && (int) $pdo->query('SELECT COUNT(*) FROM order_items')->fetchColumn() === 2, 'Failed transaction rolls back both the order and partially written lines');
    $pdo->exec('DROP TRIGGER test_order_failure');

    $pdo->prepare('UPDATE products SET name = :name, price = :price WHERE id = :id')->execute(['name' => 'Флет вайт з бази', 'price' => 97, 'id' => 'flat-white']);
    $extra = $seed[0];
    $extra['id'] = 'test-custom';
    $pdo->prepare('INSERT INTO products (id, name, description, price, category, image, sort_order) VALUES (:id, :name, :description, :price, :category, :image, :sort_order)')->execute($extra);
    initialize($environment);
    $updated = jsonBody(request($base, '/api/products/flat-white'));
    check($updated['name'] === 'Флет вайт з бази' && $updated['price'] === 97, 'API reads changes from SQLite; repeated seed preserves edits');
    check(count(jsonBody(request($base, '/api/products'))) === 19 && request($base, '/api/products/test-custom')['status'] === 200, 'Repeated seed neither duplicates products nor removes extra records');
    check((int) $pdo->query('SELECT unit_price FROM order_items WHERE order_id = 1 AND product_id = \'flat-white\'')->fetchColumn() === 95 && (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn() === 1, 'Catalog changes and repeated seed preserve historical order prices');

    $broken = startServer([...$environment, 'DB_DSN' => 'sqlite:' . $directory . '/missing/catalog.sqlite']);
    $failure = request($broken, '/api/products', headers: [$origin]);
    check($failure['status'] === 500 && jsonBody($failure) === ['error' => 'Внутрішня помилка сервера'] && $failure['headers']['access-control-allow-origin'] === 'http://localhost:5173', 'Unavailable database returns a generic JSON 500 with CORS');
    $preflight = request($broken, '/api/products', 'OPTIONS', [$origin]);
    check($preflight['status'] === 204 && $preflight['body'] === '', 'OPTIONS works without a database');
    fwrite(STDOUT, 'Passed: ' . $checks . ' checks.' . PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    $exitCode = 1;
} finally {
    $pdo = null;
    foreach ($servers as $server) {
        proc_terminate($server);
        proc_close($server);
    }
    foreach (glob($directory . '/*') as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($directory);
}
exit($exitCode);
