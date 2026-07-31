<?php

declare(strict_types=1);

namespace Stayio\Core;

use Stayio\Core\Exceptions\HttpException;

/**
 * Pattern router. Handlers are 'Controller@method' strings; the controller is
 * resolved against the namespace list from config('app.controller_namespaces'),
 * so routes.php can keep naming them unqualified.
 */
final class Router
{
    /** @var array<string, array<int, array{regex: string, params: string[], handler: string}>> */
    private array $routes = [];

    public function __construct(private readonly array $namespaces = [])
    {
    }

    public function get(string $path, string $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, string $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function put(string $path, string $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    public function patch(string $path, string $handler): void
    {
        $this->add('PATCH', $path, $handler);
    }

    public function delete(string $path, string $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    private function add(string $method, string $path, string $handler): void
    {
        $params = [];

        // '/api/kds/tickets/{id}/start' -> '#^/api/kds/tickets/([^/]+)/start$#'
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $m) use (&$params): string {
                $params[] = $m[1];

                return '([^/]+)';
            },
            $path
        );

        $this->routes[$method][] = [
            'regex'   => '#^' . rtrim((string) $regex, '/') . '/?$#',
            'params'  => $params,
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes[$request->method] ?? [] as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }

            array_shift($matches);

            return $this->call(
                $route['handler'],
                $request->withRouteParams(array_combine($route['params'], $matches))
            );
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
