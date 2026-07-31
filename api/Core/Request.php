<?php

declare(strict_types=1);

namespace Stayio\Core;

/**
 * Immutable snapshot of the incoming HTTP request.
 */
final class Request
{
    private array $routeParams = [];

    /**
     * The authenticated caller, attached by the Authenticator before the
     * controller runs. Null on routes declared with auth => false.
     *
     * @var array<string, mixed>|null
     */
    private ?array $user = null;

    private function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $body,
        public readonly array $headers,
    ) {
    }

    public static function capture(string $basePath = ''): self
    {
        $uri  = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';

        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }

        return new self(
            method:  strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            path:    '/' . trim($path, '/'),
            query:   $_GET,
            body:    self::parseBody(),
            headers: self::parseHeaders(),
        );
    }

    /**
     * PHP only populates $_POST for form encodings, and never for PUT/DELETE.
     * The Ext front end sends JSON, so the raw body is decoded here.
     */
    private static function parseBody(): array
    {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');

        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input') ?: '';
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? $decoded : [];
        }

        if ($_POST !== []) {
            return $_POST;
        }

        parse_str(file_get_contents('php://input') ?: '', $parsed);

        return is_array($parsed) ? $parsed : [];
    }

    private static function parseHeaders(): array
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    /**
     * @internal Called by the Router once a route pattern matches.
     */
    public function withRouteParams(array $params): self
    {
        $clone = clone $this;
        $clone->routeParams = $params;

        return $clone;
    }

    public function route(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    /**
     * @internal Called by the Authenticator once the caller is identified.
     * @param array<string, mixed> $user
     */
    public function withUser(array $user): self
    {
        $clone = clone $this;
        $clone->user = $user;

        return $clone;
    }

    /**
     * The authenticated caller, or null on a public route.
     *
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        return $this->user;
    }

    /**
     * The caller's id. Throws rather than returning 0, because a NOT NULL
     * `posted_by` silently becoming a bogus id is far worse than a 500 —
     * it would corrupt the audit trail.
     */
    public function userId(): int
    {
        $id = $this->user['id'] ?? null;

        if ($id === null) {
            throw new \Stayio\Core\Exceptions\HttpException(
                'No authenticated user on this request.',
                401
            );
        }

        return (int) $id;
    }

    /**
     * Does the caller hold this permission?
     *
     * Matches '*' (superuser), an exact grant, or a 'module.*' wildcard.
     * Mirrors Stayio.util.Session#can on the client.
     */
    public function can(?string $permission): bool
    {
        if ($permission === null || $permission === '') {
            return true;
        }

        $granted = $this->user['permissions'] ?? [];

        if (!is_array($granted)) {
            return false;
        }

        if (in_array('*', $granted, true) || in_array($permission, $granted, true)) {
            return true;
        }

        $dot = strpos($permission, '.');

        return $dot !== false
            && in_array(substr($permission, 0, $dot) . '.*', $granted, true);
    }

    /**
     * Body first, then query string.
     */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function all(): array
    {
        return $this->query + $this->body;
    }
}
