<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Throwable;

/**
 * Liveness probe. Public, so a load balancer or deployment script can call it
 * without a token.
 *
 * It used to answer `SELECT 1` and report "database: ok", which is true of any
 * reachable MySQL — including an empty one. A deployment whose schema import
 * had failed therefore passed its health check and then returned a bare 500 on
 * every login, with nothing anywhere to connect the two. That is the wrong
 * place to be terse: a probe exists to localise a fault, and connectivity is
 * only half of what the application needs from its database.
 *
 * The missing table names are reported rather than merely counted. They are
 * not sensitive — sql/01_schema.sql is published with the source — and naming
 * them is the difference between "something is wrong" and knowing that the
 * import stopped at `roles`.
 */
final class HealthController extends Controller
{
    /**
     * Tables without which the application cannot serve a request.
     *
     * Deliberately not all 64. This is a probe, not a migration checker: it
     * covers authentication plus one table from each major subsystem, enough
     * to tell a complete import from a partial one. `roles` leads because it
     * is the first table using DEFAULT (JSON_ARRAY()), so it is where an
     * import fails on MySQL below 8.0.13 or MariaDB below 10.2 — which is the
     * single most common way this deployment goes wrong.
     */
    private const CORE_TABLES = [
        'roles',
        'users',
        'refresh_tokens',
        'audit_logs',
        'system_config',
        'room_types',
        'rooms',
        'reservations',
        'folios',
        'folio_transactions',
    ];

    public function show(Request $request): Response
    {
        $database = 'ok';
        $healthy  = true;
        $body     = [];

        try {
            DB::selectOne('SELECT 1 AS ok');
        } catch (Throwable $e) {
            error_log('[stayio] health check database failure: ' . $e->getMessage());

            $database = 'unavailable';
            $healthy  = false;

            /*
             * A driver error is not repeatable to the caller — "Access denied
             * for user 'x'@'y'" names the account and host. A configuration
             * error we raised ourselves is different: we wrote the text, it
             * names a file to edit and nothing about the server, and the
             * person seeing it is the person deploying. Withholding it here is
             * what makes a misconfigured host silent.
             */
            if ($e instanceof HttpException) {
                $body['reason'] = $e->getMessage();
            }
        }

        if ($database === 'ok') {
            $missing = $this->missing(self::CORE_TABLES);

            if ($missing === null) {
                // information_schema itself did not answer. Report it rather
                // than claiming the schema is fine.
                $body['schema'] = 'unknown';
            } elseif ($missing !== []) {
                $body['schema']  = 'incomplete';
                $body['missing'] = $missing;
                $healthy         = false;

                $body['hint'] = 'Import sql/01_schema.sql, then 02_seed.sql, then '
                    . '04_permissions_update.sql. If the import reported an error, check '
                    . 'SELECT VERSION() — the schema needs MySQL 8.0.13+ or MariaDB 10.2+.';
            } else {
                $body['schema'] = 'ok';
            }

            /*
             * Reported, but not treated as a fault.
             *
             * The limiter fails open when this table is absent, so the system
             * genuinely is serving requests correctly and calling it degraded
             * would be false. But a security control that is off and says
             * nothing is one nobody discovers, so the probe states it — an
             * install upgraded from before sql/06_rate_limiting.sql existed
             * has working sign-in and no limit on guesses against it.
             */
            if ($this->missing(['auth_attempts']) !== []) {
                $body['rate_limiting'] = 'off';
                $body['rate_limiting_hint'] = 'Import sql/06_rate_limiting.sql to limit '
                    . 'failed sign-in attempts. Until then /api/auth/login and '
                    . '/api/auth/pin accept unlimited guesses.';
            }
        }

        $payload = [
            'status'   => $healthy ? 'ok' : 'degraded',
            'database' => $database,
            'time'     => date('c'),
        ] + $body;

        /*
         * A degraded probe answers in the error shape. Reporting
         * success:true alongside a 503 is contradictory, and the client checks
         * that flag before it looks at anything else — so a "successful"
         * response describing an unusable system is read as a working one.
         */
        if (!$healthy) {
            return Response::error('Stayio is not ready to serve requests.', 503, $payload);
        }

        return Response::item($payload);
    }

    /**
     * Which of the given tables are absent from the connected database.
     *
     * Returns null when the check could not be made, which is distinct from an
     * empty array meaning nothing is missing.
     *
     * @param  list<string> $names
     * @return string[]|null
     */
    private function missing(array $names): ?array
    {
        try {
            // One query rather than one per table: this runs on every probe.
            $rows = DB::select(
                'SELECT table_name AS name
                   FROM information_schema.tables
                  WHERE table_schema = DATABASE()
                    AND table_name IN (' . implode(',', array_fill(0, count($names), '?')) . ')',
                $names
            );
        } catch (Throwable $e) {
            error_log('[stayio] health check schema inspection failed: ' . $e->getMessage());

            return null;
        }

        // MySQL returns TABLE_NAME; the case of the key varies by version and
        // configuration, so read whichever the driver produced.
        $present = [];

        foreach ($rows as $row) {
            $value = $row['name'] ?? $row['NAME'] ?? $row['table_name'] ?? $row['TABLE_NAME'] ?? null;

            if (is_string($value)) {
                $present[] = strtolower($value);
            }
        }

        return array_values(array_diff($names, $present));
    }
}
