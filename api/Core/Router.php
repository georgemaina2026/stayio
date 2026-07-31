<?php

declare(strict_types=1);

namespace Stayio\Core;

use Stayio\Core\Contracts\Authenticator;
use Stayio\Core\Exceptions\HttpException;

/**
 * Pattern router. Handlers are 'Controller@method' strings; the controller is
 * resolved against the namespace list from config('app.controller_namespaces'),
 * so routes.php can keep naming them unqualified.
 *
 * Routes are authenticated by default. group(['auth' => false], ...) opts a
 * block out, which means a route added without thought is protected rather
 * than open.
 */
final class Router
{
    /**
     * @var array<string, array<int, array{
     *     regex: string, params: string[], handler: string,
     *     auth: bool, permission: ?string
     * }>>
     */
    private array $routes = [];

    /**
     * Stack of group options currently in scope. Routes inherit from the
     * innermost frame. Routes require authentication unless a group turns it
     * off, so forgetting to declare it fails closed.
     *
     * @var array<int, array{auth: bool, permission: ?string, prefix: string}>
     */
    private array $groupStack = [];

    /** Set by dispatch() so route handlers can reach the caller. */
    private ?Authenticator $authenticator = null;

    public function __construct(private readonly array $namespaces = [])
    {
    }

    /**
     * Supply the object that turns a request into an authenticated user.
     * Injected rather than constructed here so the router keeps no dependency
     * on the auth implementation.
     */
    public function setAuthenticator(Authenticator $authenticator): void
    {
        $this->authenticator = $authenticator;
    }

    /**
     * Declare a block of routes sharing options.
     *
     *   $router->group(['auth' => false], function (Router $r) {
     *       $r->post('/api/auth/login', 'AuthController@login');
     *   });
     *
     *   $router->group(['permission' => 'kds.view'], function (Router $r) {
     *       $r->get('/api/kds/tickets', 'KDSController@index');
     *   });
     *
     * Nesting is supported; inner frames override outer ones.
     *
     * @param array{auth?: bool, permission?: ?string, prefix?: string} $options
     */
    public function group(array $options, callable $define): void
    {
        $parent = $this->currentGroup();

        $this->groupStack[] = [
            'auth'       => $options['auth']       ?? $parent['auth'],
            'permission' => $options['permission'] ?? $parent['permission'],
            'prefix'     => $parent['prefix'] . ($options['prefix'] ?? ''),
        ];

        try {
            $define($this);
        } finally {
            // Popped in a finally so a throw while defining routes cannot leave
            // the stack dirty for whatever is declared next.
            array_pop($this->groupStack);
        }
    }

    /**
     * @return array{auth: bool, permission: ?string, prefix: string}
     */
    private function currentGroup(): array
    {
        return $this->groupStack === []
            ? ['auth' => true, 'permission' => null, 'prefix' => '']
            : $this->groupStack[count($this->groupStack) - 1];
    }

    public function get(string $path, string $handler, ?string $permission = null): void
    {
        $this->add('GET', $path, $handler, $permission);
    }

    public function post(string $path, string $handler, ?string $permission = null): void
    {
        $this->add('POST', $path, $handler, $permission);
    }

    public function put(string $path, string $handler, ?string $permission = null): void
    {
        $this->add('PUT', $path, $handler, $permission);
    }

    public function patch(string $path, string $handler, ?string $permission = null): void
    {
        $this->add('PATCH', $path, $handler, $permission);
    }

    public function delete(string $path, string $handler, ?string $permission = null): void
    {
        $this->add('DELETE', $path, $handler, $permission);
    }

    private function add(string $method, string $path, string $handler, ?string $permission = null): void
    {
        $params = [];
        $group  = $this->currentGroup();

        // '/api/kds/tickets/{id}/start' -> '#^/api/kds/tickets/([^/]+)/start$#'
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $m) use (&$params): string {
                $params[] = $m[1];

                return '([^/]+)';
            },
            $group['prefix'] . $path
        );

        $this->routes[$method][] = [
            'regex'      => '#^' . rtrim((string) $regex, '/') . '/?$#',
            'params'     => $params,
            'handler'    => $handler,
            'auth'       => $group['auth'],
            // A permission on the route wins over one inherited from the group.
            'permission' => $permission ?? $group['permission'],
        ];
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes[$request->method] ?? [] as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }

            array_shift($matches);

            $request = $request->withRouteParams(array_combine($route['params'], $matches));

            // Authenticate before the controller is touched, so a handler can
            // assume $request->user() is populated.
            if ($route['auth']) {
                if ($this->authenticator === null) {
                    throw new HttpException('No authenticator configured for a protected route.', 500);
                }

                $request = $this->authenticator->authenticate($request, $route['permission']);
            }

            return $this->call($route['handler'], $request);
        }

        // Distinguish "wrong verb" from "no such endpoint" — it is the single
        // most common mistake when wiring a new route.
        if ($this->pathExistsForAnotherMethod($request)) {
            throw new HttpException('Method ' . $request->method . ' not allowed for ' . $request->path, 405);
        }

        throw new HttpException('No route for ' . $request->method . ' ' . $request->path, 404);
    }

    private function pathExistsForAnotherMethod(Request $request): bool
    {
        foreach ($this->routes as $method => $routes) {
            if ($method === $request->method) {
                continue;
            }

            foreach ($routes as $route) {
                if (preg_match($route['regex'], $request->path)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function call(string $handler, Request $request): Response
    {
        [$controller, $method] = array_pad(explode('@', $handler, 2), 2, null);

        if ($method === null) {
            throw new HttpException("Malformed route handler '{$handler}'", 500);
        }

        $class = $this->resolve($controller);

        if ($class === null) {
            throw new HttpException("Controller '{$controller}' not found", 500);
        }

        $instance = new $class();

        if (!method_exists($instance, $method)) {
            throw new HttpException("Method '{$method}' missing on {$class}", 500);
        }

        $result = $instance->{$method}($request);

        if (!$result instanceof Response) {
            throw new HttpException("{$class}@{$method} did not return a Response", 500);
        }

        return $result;
    }

    private function resolve(string $controller): ?string
    {
        if (class_exists($controller)) {
            return $controller;
        }

        foreach ($this->namespaces as $namespace) {
            $candidate = $namespace . $controller;

            if (class_exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
