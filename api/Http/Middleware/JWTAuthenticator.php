<?php

declare(strict_types=1);

namespace Stayio\Http\Middleware;

use Stayio\Core\Contracts\Authenticator;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Core\Request;
use Stayio\Services\Auth\JWTService;

/**
 * Resolves the caller from an Authorization: Bearer header.
 *
 * Replaces JWTAuthMiddleware, which could not work as written:
 *   - It took `$request` and assigned into it as an array ($request['auth_user_id'] = ...),
 *     but Request is an object, so every assignment was a fatal error.
 *   - It called `exit` after echoing JSON, bypassing the exception handler and
 *     any open transaction rollback.
 *   - It expected a `$next` callable, but Core\Router has no middleware
 *     pipeline, so nothing ever called it in the first place.
 *   - Its department check hardcoded route-to-department mapping, duplicating
 *     the permission system it also used. Permissions alone decide here.
 */
final class JWTAuthenticator implements Authenticator
{
    public function __construct(
        private readonly JWTService $jwt = new JWTService(),
    ) {
    }

    public function authenticate(Request $request, ?string $permission = null): Request
    {
        $claims = $this->jwt->verifyAccessToken($this->extractToken($request));

        $user = [
            'id'          => (int) ($claims['sub'] ?? 0),
            'name'        => $claims['name'] ?? null,
            'permissions' => is_array($claims['permissions'] ?? null) ? $claims['permissions'] : [],
            'department'  => $claims['department'] ?? null,
            'outlet_id'   => $claims['outlet_id'] ?? null,
            'jti'         => $claims['jti'] ?? null,
        ];

        if ($user['id'] < 1) {
            throw new HttpException('Token carries no subject.', 401);
        }

        $request = $request->withUser($user);

        if (!$request->can($permission)) {
            throw new HttpException(
                'This action requires the ' . $permission . ' permission.',
                403
            );
        }

        return $request;
    }

    /**
     * Pull the bearer token out of the request.
     *
     * Some Apache configurations drop the Authorization header before PHP sees
     * it unless CGIPassAuth is on, so REDIRECT_HTTP_AUTHORIZATION is checked as
     * a fallback. The EventSource API cannot set headers at all, so the SSE
     * stream is allowed to pass its token as a query parameter.
     */
    private function extractToken(Request $request): string
    {
        $header = (string) (
            $request->header('authorization')
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? ''
        );

        if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $matches) === 1) {
            return $matches[1];
        }

        $queryToken = $request->query['access_token'] ?? null;

        if (is_string($queryToken) && $queryToken !== '') {
            return $queryToken;
        }

        throw new HttpException('Authorization header missing or malformed.', 401);
    }
}
