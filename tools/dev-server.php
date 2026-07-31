<?php
/**
 * Router for PHP's built-in server, used for local development:
 *
 *     php -S 0.0.0.0:8080 -t . tools/dev-server.php
 *
 * The built-in server does not read .htaccess, so the rewrite that sends
 * /api/* to api/index.php is reproduced here. Everything else is served as a
 * static file, with the Ext microloader falling back to index.html.
 *
 * Development only. It is single-threaded, which means one open SSE connection
 * blocks every other request — the KDS stream needs Apache or Nginx to be
 * exercised properly.
 */

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$root = dirname(__DIR__);

// The SSE stream is a real file and must be reached directly, not via the
// front controller, whose single-response lifecycle would fight it.
if (preg_match('#^/api/Stream/kds\.php$#', $path) === 1) {
    require $root . '/api/Stream/kds.php';

    return true;
}

// Everything else under /api goes through the front controller.
if (str_starts_with($path, '/api')) {
    // The built-in server does not populate this, but JWTAuthenticator checks
    // it as an Apache fallback; keeping it unset here is correct.
    require $root . '/api/index.php';

    return true;
}

$file = realpath($root . $path);

// Serve an existing file, having confirmed it is genuinely inside the project:
// realpath() collapses any ../ before the check, so a traversal attempt fails.
if ($file !== false && is_file($file) && str_starts_with($file, $root)) {
    return false;
}

// Unknown path: hand back the application shell so Ext's hash router can deal
// with it.
require $root . '/index.html';

return true;
