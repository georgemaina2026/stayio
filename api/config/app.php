<?php

declare(strict_types=1);

return [
    'name'  => 'Stayio API',
    'debug' => (bool) (getenv('STAYIO_DEBUG') ?: false),

    'timezone' => 'Africa/Nairobi',

    /*
     * Prefix to strip from REQUEST_URI before matching routes. Empty when the
     * vhost DocumentRoot is the Stayio folder itself; set to '/stayio' when it
     * is served from a subdirectory.
     */
    'base_path' => getenv('STAYIO_BASE_PATH') ?: '',

    /*
     * routes.php names controllers unqualified ('KDSController@index'). The
     * router tries each namespace below in order until the class resolves.
     */
    'controller_namespaces' => [
        'Stayio\\Http\\Controllers\\',
        'Stayio\\Http\\Controllers\\FB\\',
        'Stayio\\Http\\Controllers\\KDS\\',
        'Stayio\\Http\\Controllers\\Rooms\\',
        'Stayio\\Http\\Controllers\\Reservations\\',
        'Stayio\\Http\\Controllers\\Billing\\',
        'Stayio\\Http\\Controllers\\Inventory\\',
        'Stayio\\Http\\Controllers\\Housekeeping\\',
        'Stayio\\Http\\Controllers\\Events\\',
        'Stayio\\Http\\Controllers\\Accounting\\',
        'Stayio\\Http\\Controllers\\Purchasing\\',
        'Stayio\\Http\\Controllers\\Admin\\',
    ],

    /*
     * Origins allowed to call the API. The KDS terminals and the POS run from
     * the same host in the standard install, so this stays empty.
     */
    'cors_origins' => [],
];
