<?php

declare(strict_types=1);

namespace Stayio\Services\Auth;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\TooManyRequestsException;
use Throwable;

/**
 * Counts failed authentication attempts and refuses once there are too many.
 *
 * Failures only. Counting every attempt would let a busy front desk lock itself
 * out by signing in normally, which produces an outage rather than security,
 * and a system people are locked out of is one where the PINs get written on
 * the monitor.
 *
 * A sliding window over rows rather than a fixed-window counter: with a fixed
 * window an attacker gets the full allowance twice in quick succession by
 * arriving just before a boundary and again just after, which doubles the real
 * rate at exactly the moment it matters.
 */
final class RateLimiter
{
    /**
     * Pruning is opportunistic rather than scheduled, because a cron job is one
     * more thing to install and its absence would be silent — the table would
     * simply grow. One in fifty writes carries the cost.
     */
    private const PRUNE_PROBABILITY = 50;

    /**
     * Rows older than this are useful to nobody: every window is far shorter,
     * and the audit trail records failed logins separately and permanently.
     */
    private const PRUNE_AFTER_HOURS = 48;

    /**
     * Refuse if the key is over its limit.
     *
     * Called before verifying a credential, so a blocked caller costs one
     * indexed SELECT rather than an Argon2id verification — which matters,
     * since Argon2id is deliberately expensive and an unlimited flood of
     * attempts is a denial of service on its own.
     *
     * @throws TooManyRequestsException
     */
    public function check(string $scope, string $identifier): void
    {
        $limit = $this->limitFor($scope);

        if ($limit === null) {
            return;
        }

        [$maxAttempts, $windowSeconds] = $limit;

        $since = $this->windowStart($windowSeconds);

        $row = $this->query(
            'SELECT COUNT(*) AS failures, MIN(attempted_at) AS oldest
               FROM auth_attempts
              WHERE scope = ? AND identifier = ? AND attempted_at >= ?',
            [$scope, $identifier, $since]
        );

        if ($row === null || (int) $row['failures'] < $maxAttempts) {
            return;
        }

        /*
         * Retry-After is measured from the oldest failure still inside the
         * window, which is the moment one drops out and an attempt frees up.
         * A flat "try again in fifteen minutes" would be wrong in both
         * directions: too long for someone who mistyped once a while ago, and
         * a promise the limiter does not keep for someone still hammering.
         */
        $oldest     = strtotime((string) $row['oldest']) ?: time();
        $retryAfter = max(1, $oldest + $windowSeconds - time());

        throw new TooManyRequestsException(
            'Too many failed attempts. Try again in '
            . $this->describe($retryAfter) . '.',
            $retryAfter
        );
    }

    /**
     * Record a failure against the key.
     */
    public function recordFailure(string $scope, string $identifier): void
    {
        try {
            DB::insert('auth_attempts', [
                'scope'        => $scope,
                'identifier'   => substr($identifier, 0, 190),
                'attempted_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            // A limiter that cannot write must not break sign-in. It is a
            // control on abuse, not part of verifying the credential.
            error_log('[stayio] rate limit write failed: ' . $e->getMessage());

            return;
        }

        if (random_int(1, self::PRUNE_PROBABILITY) === 1) {
            $this->prune();
        }
    }

    /**
     * Forget a key's failures.
     *
     * Called after a successful sign-in so that someone who mistyped their
     * password four times and then got it right starts clean, rather than
     * carrying a nearly-exhausted allowance for the rest of the window.
     */
    public function clear(string $scope, string $identifier): void
    {
        try {
            DB::statement(
                'DELETE FROM auth_attempts WHERE scope = ? AND identifier = ?',
                [$scope, $identifier]
            );
        } catch (Throwable $e) {
            error_log('[stayio] rate limit clear failed: ' . $e->getMessage());
        }
    }

    /**
     * @return array{0: int, 1: int}|null Attempts and window in seconds.
     */
    private function limitFor(string $scope): ?array
    {
        $limits = config('auth.rate_limits');

        if (!is_array($limits) || !isset($limits[$scope]) || !is_array($limits[$scope])) {
            return null;
        }

        $attempts = (int) ($limits[$scope]['attempts'] ?? 0);
        $window   = (int) ($limits[$scope]['window'] ?? 0);

        // A limit of zero would refuse everyone, which is a worse failure than
        // not limiting: treat an incomplete entry as "not configured".
        if ($attempts < 1 || $window < 1) {
            return null;
        }

        return [$attempts, $window];
    }

    /**
     * The window boundary, computed by MySQL rather than PHP.
     *
     * The application and the database can disagree about the clock — a
     * different timezone, or simply drift — and attempted_at is written from
     * PHP. Deriving the boundary from the same source that stores the rows
     * keeps the comparison self-consistent.
     */
    private function windowStart(int $windowSeconds): string
    {
        $row = $this->query('SELECT NOW() - INTERVAL ? SECOND AS boundary', [$windowSeconds]);

        return (string) ($row['boundary'] ?? date('Y-m-d H:i:s', time() - $windowSeconds));
    }

    /**
     * @param array<int, mixed> $bindings
     * @return array<string, mixed>|null
     */
    private function query(string $sql, array $bindings): ?array
    {
        try {
            return DB::selectOne($sql, $bindings);
        } catch (Throwable $e) {
            /*
             * Fail open, and say so loudly in the log.
             *
             * The alternative is failing closed, which on a host where
             * 06_rate_limiting.sql was never imported would lock every account
             * out of the whole system — turning a missing table into a total
             * outage. Abuse is the lesser risk than that.
             */
            error_log('[stayio] rate limit check unavailable, allowing request: ' . $e->getMessage());

            return null;
        }
    }

    private function prune(): void
    {
        try {
            DB::statement(
                'DELETE FROM auth_attempts WHERE attempted_at < NOW() - INTERVAL ? HOUR',
                [self::PRUNE_AFTER_HOURS]
            );
        } catch (Throwable $e) {
            error_log('[stayio] rate limit prune failed: ' . $e->getMessage());
        }
    }

    private function describe(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' second' . ($seconds === 1 ? '' : 's');
        }

        $minutes = (int) ceil($seconds / 60);

        return $minutes . ' minute' . ($minutes === 1 ? '' : 's');
    }
}
