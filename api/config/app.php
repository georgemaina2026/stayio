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
     * Proxies whose forwarded headers may be believed, as addresses or CIDR
     * blocks.
     *
     * Empty means trust nothing, which is the only safe default: X-Forwarded-For
     * is a request header anyone can send, so honouring it unconditionally lets
     * a caller present a different address on every attempt and walk straight
     * through the per-IP rate limits. With this empty, REMOTE_ADDR is used and
     * headers are ignored.
     *
     * Populate it only when a reverse proxy or CDN genuinely sits in front —
     * behind Cloudflare, that means Cloudflare's published ranges. Getting this
     * wrong in the other direction is also bad: leaving it empty behind a proxy
     * keys every limit to the proxy's own address, so one bad actor exhausts
     * the allowance for everyone.
     */
    'trusted_proxies' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) (getenv('STAYIO_TRUSTED_PROXIES') ?: ''))
    ))),

    /*
     * Origins allowed to call the API. The KDS terminals and the POS run from
     * the same host in the standard install, so this stays empty.
     */
    'cors_origins' => [],
];
