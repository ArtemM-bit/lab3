<?php

declare(strict_types=1);

return [
    'dsn' => getenv('DB_DSN') ?: 'sqlite:' . __DIR__ . '/var/catalog.sqlite',
    'cors_origin' => getenv('CORS_ORIGIN') ?: 'http://localhost:5173',
];
