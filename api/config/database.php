<?php

declare(strict_types=1);

return [
    'host'     => getenv('STAYIO_DB_HOST') ?: '127.0.0.1',
    'port'     => (int) (getenv('STAYIO_DB_PORT') ?: 3306),
    'database' => getenv('STAYIO_DB_NAME') ?: 'stayio',
    'username' => getenv('STAYIO_DB_USER') ?: 'stayio',
    'password' => getenv('STAYIO_DB_PASS') ?: '',
    'charset'  => 'utf8mb4',

    'options' => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ],
];
