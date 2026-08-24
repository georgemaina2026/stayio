<?php
/**
 * Per-host configuration. Copy to local.php and edit.
 *
 *     cp api/config/local.example.php api/config/local.php
 *
 * local.php is gitignored and overrides the defaults in this directory, file by
 * file. It exists because the defaults read getenv(), which is right for a host
 * where the environment can be set — a systemd unit, a container, a shell — but
 * shared hosting such as cPanel gives PHP no environment at all. There, every
 * getenv() returns false and the application would otherwise fall back to its
 * development database credentials and development signing secret.
 *
 * Only the keys you set are overridden; everything else keeps its default.
 */

declare(strict_types=1);

return [

    'database' => [
        'host' => 'localhost',

        /*
         * cPanel prefixes every database and user with the account name, and
         * the prefix counts toward MySQL's 32-character limit — so the name you
         * type when creating it is not the name you connect to. Copy these
         * exactly from MySQL® Databases in cPanel.
         */
        'database' => 'cpanelacct_stayio',
        'username' => 'cpanelacct_stayio',
        'password' => 'CHANGE-ME',
    ],

    'jwt' => [
        /*
         * Sign with a value unique to this host. Every access and refresh token
         * is verified against it, so changing it later signs everyone out —
         * which is the correct response to a suspected leak.
         *
         * Generate one:
         *     php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
         *
         * The application refuses to issue tokens while this is left at the
         * shipped placeholder on any host that is not plainly local.
         */
        'secret' => 'CHANGE-ME-64-HEX-CHARACTERS',
    ],

    'app' => [
        /*
         * Set only when Stayio is served from a subdirectory rather than a
         * domain root — '/stayio' for example.com/stayio. Leave empty for a
         * dedicated subdomain, which is the arrangement to prefer.
         */
        'base_path' => '',

        // Never true on a public host: it puts exception detail in responses.
        'debug' => false,
    ],
];
