<?php
/**
 * Front controller. Every /api/* request lands here via .htaccess.
 */

declare(strict_types=1);

use Stayio\Core\Exceptions\Handler;
use Stayio\Core\Request;
use Stayio\Core\Router;
use Stayio\Http\Middleware\JWTAuthenticator;

require __DIR__ . '/bootstrap.php';

/*
 * Setup runs inside the try as well as dispatch.
 *
 * It used to sit outside, and anything that failed while building the router,
 * the authenticator or the route table escaped as a bare PHP fatal — a
 * text/html 500 with an empty body, no matter that the exception carried a
 * perfectly good explanation. That is the least helpful moment to lose the
 * message, because construction is exactly where misconfiguration shows up: a
 * missing signing secret, unreachable database, bad base path.
 */
try {
    $router  = new Router(config('app.controller_namespaces'));
    $request = Request::capture(config('app.base_path'));

    // Routes in routes.php require authentication unless they opt out, so the
    // authenticator must be registered before dispatch or every protected route
    // fails with a 500 rather than silently letting the request through.
    $router->setAuthenticator(new JWTAuthenticator());

    // routes.php is written against $router — keep it a plain include so the
    // route table stays readable as a flat list.
    require __DIR__ . '/routes.php';

    $router->dispatch($request)->send();
} catch (Throwable $e) {
    Handler::render($e)->send();
}
