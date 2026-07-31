<?php

declare(strict_types=1);

/*
 * Database connection.
 *
 * Values come from the environment so credentials are never committed. The
 * defaults match the local development database created by tools/db-setup.sh;
 * production must set the STAYIO_DB_* variables in the PHP-FPM pool or vhost.
 */

return [
    'host'     => getenv('STAYIO_DB_HOST') ?: '127.0.0.1',
    'port'     => (int) (getenv('STAYIO_DB_PORT') ?: 3306),
    'database' => getenv('STAYIO_DB_NAME') ?: 'stayio',
    'username' => getenv('STAYIO_DB_USER') ?: 'stayio',
    'password' => getenv('STAYIO_DB_PASS') ?: 'Stayio_Dev_2026',
    'charset'  => 'utf8mb4',

    'options' => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // Real prepared statements, not client-side interpolation.
        PDO::ATTR_EMULATE_PREPARES   => false,
        // Without this, MySQL returns DECIMAL and INT as strings, and every
        // monetary value would arrive at the Ext client as "1250.00".
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ],
];
