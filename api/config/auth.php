<?php

declare(strict_types=1);

/**
 * Authentication limits.
 *
 * Each entry allows `attempts` FAILURES within `window` seconds for one key.
 * Successful sign-ins never count, and a success clears the key.
 *
 * Set `attempts` or `window` to 0 to disable an entry. Removing the whole
 * `rate_limits` array disables limiting altogether — which is what an install
 * that has not run sql/06_rate_limiting.sql effectively gets anyway, since the
 * limiter fails open rather than locking everyone out over a missing table.
 */
return [
    'rate_limits' => [
        /*
         * Per address and username together.
         *
         * The tight limit, because it is the one that cannot catch bystanders:
         * exhausting it affects only further attempts on that same username
         * from that same address.
         */
        'login' => [
            'attempts' => (int) (getenv('STAYIO_RATE_LOGIN_ATTEMPTS') ?: 10),
            'window'   => (int) (getenv('STAYIO_RATE_LOGIN_WINDOW') ?: 900),
        ],

        /*
         * Per address, across all usernames.
         *
         * Without this, the limit above is trivially evaded by rotating the
         * username — ten guesses each against a hundred accounts is a thousand
         * attempts and never trips a per-username counter. Set higher, because
         * a whole property may share one NAT address and this one can affect
         * colleagues.
         */
        'login_ip' => [
            'attempts' => (int) (getenv('STAYIO_RATE_LOGIN_IP_ATTEMPTS') ?: 50),
            'window'   => (int) (getenv('STAYIO_RATE_LOGIN_IP_WINDOW') ?: 900),
        ],

        /*
         * Per address. There is no username to key on — /api/auth/pin is given
         * only a PIN, and checks it against every account that has one.
         *
         * This is the limit that justified the work. Six digits is a million
         * values, and a PIN issues the same session as a password. At 20 per
         * ten minutes an exhaustive search needs about 95 years, where
         * unlimited attempts needs an afternoon.
         *
         * Not tighter, because these are shared terminals: several staff use
         * one till, mistyping a PIN on a touchscreen is ordinary, and locking
         * out the POS mid-service is its own kind of failure.
         */
        'pin' => [
            'attempts' => (int) (getenv('STAYIO_RATE_PIN_ATTEMPTS') ?: 20),
            'window'   => (int) (getenv('STAYIO_RATE_PIN_WINDOW') ?: 600),
        ],

        /*
         * Per address. Refresh tokens are single-use and rotated, so repeated
         * failures mean either a replayed stolen token or someone guessing.
         * Generous, because a legitimate client retries a refresh when a
         * connection drops mid-request.
         */
        'refresh' => [
            'attempts' => (int) (getenv('STAYIO_RATE_REFRESH_ATTEMPTS') ?: 30),
            'window'   => (int) (getenv('STAYIO_RATE_REFRESH_WINDOW') ?: 900),
        ],
    ],
];
