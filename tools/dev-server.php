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

/*
 * A missing asset must 404, not fall through to the shell.
 *
 * Serving index.html for a missing .js file makes Ext.Loader parse HTML as
 * JavaScript, and the only symptom is "Uncaught SyntaxError: Unexpected token
 * '<'" against a file that looks like it loaded fine — which says nothing about
 * the real problem, that the class does not exist.
 */
$assetExtensions = ['js', 'css', 'json', 'map', 'png', 'jpg', 'jpeg', 'gif', 'svg',
                    'woff', 'woff2', 'ttf', 'eot', 'ico'];

if (in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $assetExtensions, true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "404 Not Found: {$path}\n";

    return true;
}

// Any other unknown path is a client-side route: hand back the shell and let
// Ext's hash router deal with it.
require $root . '/index.html';

return true;
