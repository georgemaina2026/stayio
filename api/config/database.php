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
        // Returns INT and FLOAT columns as PHP numbers rather than strings.
        //
        // DECIMAL is deliberately still returned as a string by PDO even with
        // this off, because no PHP float can represent every DECIMAL(12,2)
        // exactly. Money therefore arrives at the client as "4500.00", which is
        // correct — the Ext models declare those fields as 'number' and convert
        // at the edge rather than risking a rounding error in transit.
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ],
];
