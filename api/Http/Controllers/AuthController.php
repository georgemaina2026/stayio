<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\AuditLog;
use Stayio\Models\User;
use Stayio\Services\Auth\JWTService;
use Stayio\Services\Auth\RateLimiter;
use Stayio\Support\ClientIp;

/**
 * Login, token refresh, logout and the current-user probe.
 *
 * A full rewrite. The previous version could not run at all: it had no
 * namespace, called Eloquent (`User::where(...)->first()`) against a project
 * with no ORM, echoed JSON instead of returning a Response — which the Router
 * rejects — and read `$user->role->permissions` through a relationship that
 * was never defined.
 */
final class AuthController extends Controller
{
    public function __construct(
        private readonly JWTService $jwt = new JWTService(),
        private readonly RateLimiter $limiter = new RateLimiter(),
    ) {
    }

    /**
     * The address to key rate limits on.
     *
     * Falls back to a literal when there is none — CLI, or a server that did
     * not set REMOTE_ADDR. Sharing one bucket is the right behaviour there:
     * unattributable attempts should still be counted, not exempted.
     */
    private function limitKey(): string
    {
        return ClientIp::resolve() ?? 'unknown';
    }

    /**
     * POST /api/auth/login
     */
    public function login(Request $request): Response
    {
        $input = $this->validate($request, [
            'username' => 'required|string',
            'password' => 'required|string',
            'device'   => 'string',
        ]);

        $ip = $this->limitKey();

        // Two keys. Per-username-and-address is the tight one and catches
        // nobody else; per-address alone stops the same limit being walked
        // around by rotating the username, which would otherwise give ten
        // guesses against every account for free.
        $perUser = $ip . '|' . strtolower($input['username']);

        // Checked before the hash comparison: Argon2id is deliberately slow, so
        // an unmetered flood of attempts is a denial of service regardless of
        // whether any of them guess correctly.
        $this->limiter->check('login', $perUser);
        $this->limiter->check('login_ip', $ip);

        $user = User::findActiveByUsername($input['username']);

        // Verify against a dummy hash when the user is absent so the response
        // time does not reveal whether the username exists. Without this, an
        // attacker can enumerate valid accounts by timing alone.
        $hash = $user['password_hash'] ?? self::DUMMY_HASH;

        if (!password_verify($input['password'], $hash) || $user === null) {
            AuditLog::record(
                $user['id'] ?? null,
                'LOGIN_FAILED',
                'user',
                $user['id'] ?? null,
                null,
                ['username' => $input['username']]
            );

            $this->limiter->recordFailure('login', $perUser);
            $this->limiter->recordFailure('login_ip', $ip);

            // One message for both cases, for the same reason.
            throw new HttpException('Invalid username or password.', 401);
        }

        /*
         * Only the per-username bucket is cleared, so a few fumbled attempts
         * followed by the right password do not leave the allowance nearly
         * spent. Presenting that account's password is proof of identity for
         * that account, so forgetting its failures costs nothing.
         *
         * The per-address bucket is deliberately left to expire on its own.
         * Clearing it here was the first implementation and it was wrong:
         * anyone holding one valid credential could reset the address-wide
         * counter whenever they liked, and so spray usernames indefinitely by
         * signing in successfully every few attempts — which is precisely the
         * attack that limit exists to stop. It is set loosely enough that
         * ordinary mistyping across a shared address does not reach it.
         */
        $this->limiter->clear('login', $perUser);

        return $this->grant($user, $input['device'] ?? 'web', 'LOGIN');
    }

    /**
     * POST /api/auth/pin
     *
     * Terminal login for POS and KDS stations, where typing a full password on
     * a shared touchscreen is impractical. PINs are short, so this is only
     * acceptable because the terminal is on the property network and the PIN
     * identifies rather than truly authenticates.
     */
    public function pin(Request $request): Response
    {
        $input = $this->validate($request, [
            'pin'    => 'required|string',
            'device' => 'string',
        ]);

        $ip = $this->limitKey();

        /*
         * Address only: this endpoint is handed a PIN and nothing else, so
         * there is no account to key on until one matches.
         *
         * This is the limit the whole mechanism was added for. Six digits is a
         * million values and a PIN issues the same token pair as a password, so
         * without a limit here the shorter credential quietly sets the security
         * of the entire system.
         */
        $this->limiter->check('pin', $ip);

        // Every candidate is checked so the work done does not depend on which
        // user matches, and no early return leaks position in the list.
        $matched = null;

        foreach (User::withPins() as $candidate) {
            if (password_verify($input['pin'], (string) $candidate['pin_hash'])) {
                $matched = $candidate;
            }
        }

        if ($matched === null) {
            $this->limiter->recordFailure('pin', $ip);

            AuditLog::record(null, 'LOGIN_PIN_FAILED', 'user', null, null, ['ip' => $ip]);

            throw new HttpException('PIN not recognised.', 401);
        }

        /*
         * Not cleared, for the same reason, and it matters more here.
         *
         * A PIN is only six digits. If a correct PIN reset the counter, someone
         * holding any one valid PIN — a server's, say — could interleave their
         * own successful sign-ins with guesses and search the whole space for
         * an administrator's PIN unimpeded. Twenty attempts per ten minutes is
         * generous for a shared touchscreen, so the bucket is allowed to
         * simply age out.
         */

        return $this->grant($matched, $input['device'] ?? 'terminal', 'LOGIN_PIN');
    }

    /**
     * POST /api/auth/refresh
     *
     * Public: the access token is by definition expired at this point, so the
     * refresh token is the only credential presented.
     */
    public function refresh(Request $request): Response
    {
        $input = $this->validate($request, ['refresh_token' => 'required|string']);

        $ip = $this->limitKey();

        // Refresh tokens are single-use and rotated, so a run of failures is
        // either a replayed stolen token or guesswork. Neither deserves an
        // unlimited number of tries.
        $this->limiter->check('refresh', $ip);

        try {
            $tokens = $this->jwt->rotate(
                $input['refresh_token'],
                // Permissions are re-read from the database on every refresh,
                // so a role change takes effect within one access-token
                // lifetime rather than persisting for the whole week the
                // refresh token is valid.
                static function (int $userId): array {
                    $user = User::findActiveById($userId);

                    if ($user === null) {
                        throw new HttpException('Account is no longer active.', 401);
                    }

                    return User::tokenClaims($user);
                }
            );
        } catch (HttpException $e) {
            $this->limiter->recordFailure('refresh', $ip);

            throw $e;
        }

        // Not cleared: one valid refresh token would otherwise reset the
        // address's allowance on every rotation.

        return Response::item($tokens);
    }

    /**
     * POST /api/auth/logout
     */
    public function logout(Request $request): Response
    {
        $refreshToken = $request->input('refresh_token');

        if (is_string($refreshToken) && $refreshToken !== '') {
            $this->jwt->revokeByToken($refreshToken);
        } elseif ($request->user() !== null) {
            // No token supplied: revoke every session for this user rather than
            // leaving a usable refresh token behind after an explicit logout.
            $this->jwt->revokeAllForUser($request->userId());
        }

        AuditLog::record($request->user()['id'] ?? null, 'LOGOUT', 'user', $request->user()['id'] ?? null);

        return $this->ok('Signed out.');
    }

    /**
     * GET /api/auth/me
     *
     * Lets a client holding a stored token confirm it is still good, and pick
     * up a permission change, without a full sign-in.
     */
    public function me(Request $request): Response
    {
        $user = User::findActiveById($request->userId());

        if ($user === null) {
            throw new HttpException('Account is no longer active.', 401);
        }

        return Response::item(User::publicProfile($user));
    }

    // ------------------------------------------------------------------------

    /**
     * Issue tokens for a verified user and record the event.
     *
     * @param array<string, mixed> $user
     */
    private function grant(array $user, string $device, string $auditAction): Response
    {
        $userId = (int) $user['id'];

        $tokens = $this->jwt->issueTokenPair($userId, User::tokenClaims($user), $device);

        User::touchLastLogin($userId);
        AuditLog::record($userId, $auditAction, 'user', $userId, null, ['device' => $device]);

        return Response::item($tokens + ['user' => User::publicProfile($user)]);
    }

    /**
     * A valid Argon2id hash of a value no password will match, used to keep the
     * failure path's cost the same as the success path's.
     */
    private const DUMMY_HASH =
        '$argon2id$v=19$m=65536,t=4,p=1$MWdUcElET0hPZ0hFQndmNA$9IisKCk+pSrJBtzUTSgv0qK8xe9o6JKQ55cAjVglvJI';
}
