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

/*
 * Settings come from pos/api/config/local.php first, then the environment.
 *
 * The config file exists because cPanel gives PHP no environment at all, so a
 * getenv()-only arrangement silently falls back to whatever default is written
 * here — and a default password in a file that ships with the source is a
 * published password. The main API reads api/config/local.php for the same
 * reason.
 *
 * Everything except the password keeps a working default: a host, a database
 * name and a user name are not secrets. The password deliberately has none.
 */
$posLocal = [];
$posLocalFile = __DIR__ . '/config/local.php';

if (is_file($posLocalFile)) {
    $posLoaded = require $posLocalFile;
    $posLocal  = is_array($posLoaded) ? $posLoaded : [];
}

if (!function_exists('pos_db_setting')) {
    /**
     * config/local.php wins over the environment, which wins over the default.
     *
     * @param  array       $local   Values from config/local.php.
     * @param  string      $key     Key within that file.
     * @param  string      $env     Environment variable to fall back to.
     * @param  string|null $default Used when neither is set; null means required.
     * @return string|null
     */
    function pos_db_setting(array $local, string $key, string $env, ?string $default = null): ?string
    {
        if (isset($local[$key]) && $local[$key] !== '') {
            return (string) $local[$key];
        }

        $value = getenv($env);

        return ($value !== false && $value !== '') ? $value : $default;
    }
}

$HostName     = pos_db_setting($posLocal, 'host', 'POS_DB_HOST', '127.0.0.1');
$DatabaseName = pos_db_setting($posLocal, 'database', 'POS_DB_NAME', 'protech_pos');
$HostUser     = pos_db_setting($posLocal, 'username', 'POS_DB_USER', 'pos_app');
$HostPass     = pos_db_setting($posLocal, 'password', 'POS_DB_PASS');
$HostPort     = pos_db_setting($posLocal, 'port', 'POS_DB_PORT', '3306');

if ($HostPass === null) {
    /*
     * Refuse rather than guess. A hardcoded fallback here would be a password
     * anyone can read in the repository, and it would be used on exactly the
     * hosts that cannot set an environment variable.
     *
     * Said in plain text because conn.php is included by endpoints that return
     * JSON and by ones that return HTML, and a bare 500 gives whoever is
     * setting the system up nothing to work with.
     */
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');

    $posMessage = [
        'The POS database password is not configured.',
        '',
        'Copy pos/api/config/local.example.php to pos/api/config/local.php',
        "and set the password for the '" . $HostUser . "' account, or set",
        'POS_DB_PASS in the environment.',
        '',
        'Create the account itself with tools/pos-db-user.sh.',
    ];

    exit(implode(PHP_EOL, $posMessage) . PHP_EOL);
}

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
