<?php

declare(strict_types=1);

namespace Stayio\Services\Auth;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Support\ClientIp;

/**
 * Issues and verifies JWTs, and manages refresh-token rotation.
 *
 * HS256 is implemented directly rather than through firebase/php-jwt: the
 * previous version imported that library, but this project has no Composer and
 * no vendor directory, so every call into it was a fatal error. HMAC-SHA256
 * over two base64url segments is a small enough surface to own, and it keeps
 * deployment to a file copy as api/bootstrap.php intends.
 *
 * Two changes of substance from the version this replaces:
 *
 *   - It stored `hash('sha256', $jti)` as token_hash. The jti is a public claim
 *     inside the token, so that hash was derivable by anyone holding the token
 *     and bound to nothing secret. The full token string is hashed here.
 *   - It issued the access and refresh token with the *same* jti, so revoking
 *     one revoked both and a lookup by jti could not tell them apart. They now
 *     get independent identifiers.
 *
 * Access tokens carry the permission set so an ordinary request needs no
 * database round trip. Refresh tokens are stored hashed and are single-use.
 */
final class JWTService
{
    private string $secret;
    private string $algorithm;
    private string $issuer;
    private string $audience;
    private int $accessTtl;
    private int $refreshTtl;
    private int $leeway;

    public function __construct()
    {
        $config = config('jwt');

        $this->secret     = (string) $config['secret'];
        $this->algorithm  = (string) $config['algorithm'];
        $this->issuer     = (string) $config['issuer'];
        $this->audience   = (string) $config['audience'];
        $this->accessTtl  = (int) $config['access_ttl'];
        $this->refreshTtl = (int) $config['refresh_ttl'];
        $this->leeway     = (int) $config['leeway'];

        /*
         * Refuse the shipped placeholder secret anywhere but a local machine.
         *
         * This used to require STAYIO_ENV === 'production' before it would
         * complain, which inverted the safety: shared hosting supplies no
         * environment at all, so on the one platform least able to set an
         * environment variable the check silently switched itself off and the
         * app served tokens signed with a secret published in this repository.
         *
         * The test is now the reverse — the placeholder is tolerated only when
         * the request plainly comes from a development host, so a deployment
         * that forgets to configure a secret fails loudly instead of running
         * wide open. Tokens anyone can forge are worse than an outage.
         */
        if (str_starts_with($this->secret, 'insecure-development') && !self::isLocalHost()) {
            throw new HttpException(
                'A unique JWT signing secret must be configured before this host '
                . 'can issue tokens. Set jwt.secret in api/config/local.php, or '
                . 'the STAYIO_JWT_SECRET environment variable.',
                500
            );
        }

        if ($this->algorithm !== 'HS256') {
            throw new HttpException("Unsupported JWT algorithm '{$this->algorithm}'.", 500);
        }
    }

    /**
     * Is this request being served from a development machine?
     *
     * Deliberately narrow. Anything not obviously local is treated as a real
     * deployment, because the cost of being wrong in that direction is a 500
     * during setup, while being wrong the other way means forgeable tokens on
     * a public host.
     */
    private static function isLocalHost(): bool
    {
        // A CLI run — migrations, the queue worker, tests — is never a
        // token-issuing web request.
        if (PHP_SAPI === 'cli') {
            return true;
        }

        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));

        // Strip any port before matching, or 'localhost:8973' misses.
        $host = explode(':', $host)[0];

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return true;
        }

        // A .test / .local / .localhost development domain.
        return (bool) preg_match('/\.(test|local|localhost|internal)$/', $host);
    }

    // -- Issuing -------------------------------------------------------------

    /**
     * Mint an access/refresh pair for a user.
     *
     * @param array<string, mixed> $claims Extra access-token claims:
     *        permissions, department, outlet_id.
     * @return array{access_token: string, refresh_token: string, expires_in: int, token_type: string}
     */
    public function issueTokenPair(int $userId, array $claims = [], ?string $device = null): array
    {
        $now = time();

        $access = $this->encode([
            'iss'         => $this->issuer,
            'aud'         => $this->audience,
            'iat'         => $now,
            'nbf'         => $now,
            'exp'         => $now + $this->accessTtl,
            'sub'         => $userId,
            'jti'         => bin2hex(random_bytes(16)),
            'type'        => 'access',
            'permissions' => $claims['permissions'] ?? [],
            'department'  => $claims['department'] ?? null,
            'outlet_id'   => $claims['outlet_id'] ?? null,
            'name'        => $claims['name'] ?? null,
        ]);

        // The refresh token deliberately carries no permissions: it is only
        // ever exchanged, never used to authorise a request, so embedding a
        // permission set that could go stale would be a liability.
        $refreshJti = bin2hex(random_bytes(16));

        $refresh = $this->encode([
            'iss'  => $this->issuer,
            'aud'  => $this->audience,
            'iat'  => $now,
            'nbf'  => $now,
            'exp'  => $now + $this->refreshTtl,
            'sub'  => $userId,
            'jti'  => $refreshJti,
            'type' => 'refresh',
        ]);

        $this->storeRefreshToken($userId, $refreshJti, $refresh, $device);

        return [
            'access_token'  => $access,
            'refresh_token' => $refresh,
            'expires_in'    => $this->accessTtl,
            'token_type'    => 'Bearer',
        ];
    }

    /**
     * Exchange a refresh token for a new pair, revoking the one presented.
     *
     * Rotation is single-use: presenting the same refresh token twice fails.
     * That makes replay detectable rather than silently granting a session.
     *
     * @param callable(int): array $claimsResolver Given a user id, returns the
     *        claims for the new access token. Injected so this service need not
     *        know how permissions are assembled.
     */
    public function rotate(string $refreshToken, callable $claimsResolver, ?string $device = null): array
    {
        $payload = $this->decode($refreshToken);

        if (($payload['type'] ?? null) !== 'refresh') {
            throw new HttpException('Not a refresh token.', 401);
        }

        $userId = (int) ($payload['sub'] ?? 0);
        $jti    = (string) ($payload['jti'] ?? '');

        $stored = DB::selectOne(
            'SELECT id, user_id, revoked, expires_at
               FROM refresh_tokens
              WHERE token_jti = ? AND token_hash = ?',
            [$jti, $this->hash($refreshToken)]
        );

        if ($stored === null) {
            throw new HttpException('Refresh token not recognised.', 401);
        }

        if ((int) $stored['revoked'] === 1) {
            // A revoked token being presented means either a replay or a stolen
            // token. Revoke the user's whole family so the legitimate holder is
            // forced to re-authenticate as well.
            $this->revokeAllForUser($userId);

            throw new HttpException('Refresh token already used. Please sign in again.', 401);
        }

        if (strtotime((string) $stored['expires_at']) < time()) {
            throw new HttpException('Refresh token expired.', 401);
        }

        return DB::transaction(function () use ($stored, $userId, $claimsResolver, $device): array {
            DB::update(
                'refresh_tokens',
                ['revoked' => 1],
                'id = :where_id',
                ['where_id' => (int) $stored['id']]
            );

            return $this->issueTokenPair($userId, $claimsResolver($userId), $device);
        });
    }

    // -- Verifying -----------------------------------------------------------

    /**
     * Verify an access token and return its claims.
     */
    public function verifyAccessToken(string $token): array
    {
        $payload = $this->decode($token);

        if (($payload['type'] ?? null) !== 'access') {
            throw new HttpException('Not an access token.', 401);
        }

        return $payload;
    }

    /**
     * Decode and validate signature, timing and provenance.
     *
     * @return array<string, mixed>
     */
    public function decode(string $token): array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            throw new HttpException('Malformed token.', 401);
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        $header = json_decode($this->base64UrlDecode($headerB64), true);

        if (!is_array($header)) {
            throw new HttpException('Malformed token header.', 401);
        }

        // Pin verification to the configured algorithm. Trusting the header's
        // `alg` is how the "alg: none" and RS256-to-HS256 confusion attacks
        // work: the header is attacker-controlled and must never be allowed to
        // select how the token is checked.
        if (($header['alg'] ?? null) !== $this->algorithm) {
            throw new HttpException('Unexpected token algorithm.', 401);
        }

        // Constant-time comparison, so a timing side channel cannot be used to
        // discover a valid signature byte by byte.
        if (!hash_equals($this->sign($headerB64 . '.' . $payloadB64), $signatureB64)) {
            throw new HttpException('Token signature is invalid.', 401);
        }

        $payload = json_decode($this->base64UrlDecode($payloadB64), true);

        if (!is_array($payload)) {
            throw new HttpException('Malformed token payload.', 401);
        }

        $now = time();

        if (isset($payload['nbf']) && $now + $this->leeway < (int) $payload['nbf']) {
            throw new HttpException('Token is not yet valid.', 401);
        }

        if (isset($payload['exp']) && $now - $this->leeway >= (int) $payload['exp']) {
            // The distinct code lets the client attempt a silent refresh rather
            // than dumping the user straight back to the login screen.
            throw new HttpException('Token has expired.', 401, ['code' => 'TOKEN_EXPIRED']);
        }

        if (isset($payload['aud']) && $payload['aud'] !== $this->audience) {
            throw new HttpException('Token audience mismatch.', 401);
        }

        if (isset($payload['iss']) && $payload['iss'] !== $this->issuer) {
            throw new HttpException('Token issuer mismatch.', 401);
        }

        return $payload;
    }

    // -- Refresh token storage -----------------------------------------------

    private function storeRefreshToken(int $userId, string $jti, string $token, ?string $device): void
    {
        DB::insert('refresh_tokens', [
            'user_id'    => $userId,
            'token_jti'  => $jti,
            'token_hash' => $this->hash($token),
            'expires_at' => date('Y-m-d H:i:s', time() + $this->refreshTtl),
            'ip_address' => ClientIp::resolve(),
            'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? $device ?? ''), 0, 255),
        ]);
    }

    public function revokeByToken(string $refreshToken): void
    {
        DB::statement(
            'UPDATE refresh_tokens SET revoked = 1 WHERE token_hash = ?',
            [$this->hash($refreshToken)]
        );
    }

    public function revokeByJti(string $jti): void
    {
        DB::statement('UPDATE refresh_tokens SET revoked = 1 WHERE token_jti = ?', [$jti]);
    }

    public function revokeAllForUser(int $userId): void
    {
        DB::statement(
            'UPDATE refresh_tokens SET revoked = 1 WHERE user_id = ? AND revoked = 0',
            [$userId]
        );
    }

    /**
     * Housekeeping for the queue worker: drop long-expired rows.
     *
     * @return int Rows removed.
     */
    public function pruneExpired(int $graceDays = 7): int
    {
        return DB::statement(
            'DELETE FROM refresh_tokens WHERE expires_at < DATE_SUB(NOW(), INTERVAL ? DAY)',
            [$graceDays]
        );
    }

    // -- Primitives ----------------------------------------------------------

    private function encode(array $payload): string
    {
        $header = $this->base64UrlEncode((string) json_encode([
            'typ' => 'JWT',
            'alg' => $this->algorithm,
        ]));

        $body = $this->base64UrlEncode((string) json_encode($payload));

        return $header . '.' . $body . '.' . $this->sign($header . '.' . $body);
    }

    private function sign(string $signingInput): string
    {
        return $this->base64UrlEncode(hash_hmac('sha256', $signingInput, $this->secret, true));
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): string
    {
        return (string) base64_decode(
            str_pad(
                strtr($encoded, '-_', '+/'),
                (int) (ceil(strlen($encoded) / 4) * 4),
                '=',
                STR_PAD_RIGHT
            ),
            true
        );
    }
}
