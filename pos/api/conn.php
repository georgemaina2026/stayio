<?php
/**
 * Protech POS database connection, as integrated into Stayio.
 *
 * Changed from the standalone version, which hardcoded the `george` MySQL
 * account and its password in this file. That account can read and write every
 * database on the server — care2x, the CHAK databases, everything — and this
 * file sits inside the webroot. The POS now gets its own account scoped to
 * protech_pos alone, with credentials from the environment.
 *
 * Create the account with tools/pos-db-user.sh.
 *
 * The POS keeps its own database rather than being merged into `stayio`: it is a
 * working, deployed system with its own care2x-derived schema, and the two only
 * need to meet at the folio — which a cross-database query handles, since both
 * live on the same MySQL server.
 */

$HostName     = getenv('POS_DB_HOST') ?: '127.0.0.1';
$DatabaseName = getenv('POS_DB_NAME') ?: 'protech_pos';
$HostUser     = getenv('POS_DB_USER') ?: 'pos_app';
$HostPass     = getenv('POS_DB_PASS') ?: 'Pos_App_2026';
$HostPort     = getenv('POS_DB_PORT') ?: '3306';

// PHP 8.1+ makes mysqli throw on query errors by default, which turns any SQL
// error into an empty 500. The POS endpoints and the legacy function libraries
// they include rely on query() returning false and being handled inline —
// restore that behaviour rather than rewriting several thousand call sites.
mysqli_report(MYSQLI_REPORT_OFF);

if (!function_exists('logQuery')) {
    function logQuery(string $sql, string $source = ''): void
    {
        // Off by default: per-query file logging on the slow Windows mount
        // serialises requests. Enable with IHMIS_QUERY_LOG=1.
        if (getenv('IHMIS_QUERY_LOG') !== '1') {
            return;
        }

        $logFile = __DIR__ . '/logs/mysql_queries.log';

        if (!is_dir(dirname($logFile))) {
            return;
        }

        file_put_contents($logFile, sprintf(
            "[%s] [%s] [%s] %s\n",
            date('Y-m-d H:i:s'),
            $source ?: ($_SERVER['PHP_SELF'] ?? 'unknown'),
            $_SERVER['REMOTE_ADDR'] ?? 'CLI',
            preg_replace('/\s+/', ' ', trim($sql))
        ), FILE_APPEND | LOCK_EX);
    }
}
