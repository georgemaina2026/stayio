<?php

declare(strict_types=1);

/*
 * JWT signing configuration.
 *
 * The secret MUST come from the environment in production. The development
 * fallback is deliberately obvious: if it ever appears in a deployed
 * environment the check in JWTService::__construct() refuses to sign with it
 * when STAYIO_ENV=production, rather than silently issuing forgeable tokens.
 */

return [
    'secret' => getenv('STAYIO_JWT_SECRET') ?: 'insecure-development-secret-change-me',

    'algorithm' => 'HS256',

    'issuer'   => getenv('STAYIO_JWT_ISSUER') ?: 'stayio.api',
    'audience' => getenv('STAYIO_JWT_AUDIENCE') ?: 'stayio.client',

    /*
     * Access tokens are short-lived because they are not revocable: nothing is
     * checked against the database on a normal request, which is what makes
     * them cheap. One hour bounds the damage from a leaked token.
     */
    'access_ttl' => (int) (getenv('STAYIO_JWT_ACCESS_TTL') ?: 3600),

    /*
     * Refresh tokens are long-lived but single-use and stored hashed, so they
     * can be revoked and replay is detectable.
     */
    'refresh_ttl' => (int) (getenv('STAYIO_JWT_REFRESH_TTL') ?: 604800),

    /*
     * Tolerance for clock skew between the API and its clients when checking
     * nbf/exp. Kitchen and POS terminals are rarely NTP-synced.
     */
    'leeway' => 60,
];
