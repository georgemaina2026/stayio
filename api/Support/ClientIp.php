<?php

declare(strict_types=1);

namespace Stayio\Support;

/**
 * The address a request actually came from.
 *
 * This exists because rate limiting is only as good as its key. `REMOTE_ADDR`
 * is set by the web server from the TCP peer and cannot be forged;
 * `X-Forwarded-For` is a request header, so anyone can send one. Reading the
 * forwarded header unconditionally — which is the common shortcut — makes every
 * per-IP limit bypassable by sending a different value each attempt, and turns
 * the limiter into decoration.
 *
 * So nothing is trusted by default: with `app.trusted_proxies` empty, this
 * returns `REMOTE_ADDR` and ignores every header. Only when the immediate peer
 * is a configured proxy is the forwarded chain consulted, because only then
 * does something known to be honest sit between us and the client.
 */
final class ClientIp
{
    /**
     * Headers a trusted proxy may use to name the original client, in order of
     * preference. The single-value ones are checked first: a proxy that sets
     * them is stating the client directly, whereas X-Forwarded-For is a chain
     * whose left-hand entries may have come from the client itself.
     */
    private const FORWARDED_HEADERS = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_REAL_IP',
    ];

    public static function resolve(): ?string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? null;

        if (!is_string($remote) || $remote === '') {
            // CLI, or a server that did not set it. There is no client.
            return null;
        }

        $trusted = config('app.trusted_proxies');
        $trusted = is_array($trusted) ? $trusted : [];

        if ($trusted === [] || !self::matchesAny($remote, $trusted)) {
            return $remote;
        }

        foreach (self::FORWARDED_HEADERS as $header) {
            $value = $_SERVER[$header] ?? null;

            if (is_string($value) && self::isIp(trim($value))) {
                return trim($value);
            }
        }

        return self::fromForwardedFor($trusted) ?? $remote;
    }

    /**
     * The client from an X-Forwarded-For chain.
     *
     * Walked right to left, not left to right. The left-most entry is the one
     * usually described as "the client", but a client that sends its own
     * X-Forwarded-For has its value preserved at the left when the proxy
     * appends — so reading from the left reads whatever the attacker wrote.
     * Each proxy appends the peer it saw, so the right-hand end is the part we
     * know is real; the first entry from the right that is not itself a trusted
     * proxy is the earliest address we have any reason to believe.
     *
     * @param list<string> $trusted
     */
    private static function fromForwardedFor(array $trusted): ?string
    {
        $header = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;

        if (!is_string($header) || $header === '') {
            return null;
        }

        $chain = array_reverse(array_map('trim', explode(',', $header)));

        foreach ($chain as $candidate) {
            // A port may be appended on IPv4, and IPv6 may arrive bracketed.
            $candidate = self::stripPort($candidate);

            if (!self::isIp($candidate)) {
                continue;
            }

            if (!self::matchesAny($candidate, $trusted)) {
                return $candidate;
            }
        }

        return null;
    }

    private static function stripPort(string $value): string
    {
        if (str_starts_with($value, '[')) {
            $close = strpos($value, ']');

            return $close === false ? $value : substr($value, 1, $close - 1);
        }

        // Only strip on IPv4: a bare IPv6 address is full of colons.
        if (substr_count($value, ':') === 1) {
            return substr($value, 0, (int) strpos($value, ':'));
        }

        return $value;
    }

    private static function isIp(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * @param list<string> $patterns Exact addresses or CIDR blocks.
     */
    private static function matchesAny(string $ip, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (!is_string($pattern) || $pattern === '') {
                continue;
            }

            if (str_contains($pattern, '/') ? self::inCidr($ip, $pattern) : $ip === $pattern) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an address falls inside a CIDR block.
     *
     * Compared on packed bytes so one implementation covers IPv4 and IPv6 —
     * Cloudflare and most load balancers publish both.
     */
    private static function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr, 2);

        if (!self::isIp($ip) || !self::isIp($subnet) || !ctype_digit($bits)) {
            return false;
        }

        $ipBytes     = inet_pton($ip);
        $subnetBytes = inet_pton($subnet);

        // Never compare an IPv4 address against an IPv6 block, or vice versa:
        // the packed lengths differ and a prefix comparison would be nonsense.
        if ($ipBytes === false || $subnetBytes === false || strlen($ipBytes) !== strlen($subnetBytes)) {
            return false;
        }

        $bits = (int) $bits;

        if ($bits < 0 || $bits > strlen($ipBytes) * 8) {
            return false;
        }

        $wholeBytes = intdiv($bits, 8);

        if ($wholeBytes > 0 && substr($ipBytes, 0, $wholeBytes) !== substr($subnetBytes, 0, $wholeBytes)) {
            return false;
        }

        $remainder = $bits % 8;

        if ($remainder === 0) {
            return true;
        }

        $mask = 0xFF << (8 - $remainder) & 0xFF;

        return (ord($ipBytes[$wholeBytes]) & $mask) === (ord($subnetBytes[$wholeBytes]) & $mask);
    }
}
