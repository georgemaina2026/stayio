<?php
/**
 * Protech POS database settings for this host.
 *
 * Copy to local.php and fill in. local.php is gitignored and is excluded from
 * release builds, so each environment keeps its own credentials and none of
 * them travel with the source.
 *
 * This file exists because cPanel gives PHP no environment. Where you can set
 * environment variables, POS_DB_HOST / POS_DB_NAME / POS_DB_USER /
 * POS_DB_PASS / POS_DB_PORT work instead, and this file wins over them.
 *
 * Only the password is mandatory; the rest fall back to sensible defaults.
 * Create the account with tools/pos-db-user.sh.
 */

return [
    'host'     => '127.0.0.1',
    'database' => 'protech_pos',
    'username' => 'pos_app',

    // No default anywhere in the code: a password shipped with the source is a
    // published password. Avoid '#' — MySQL option files read it as a comment
    // and truncate the value, which looks like a wrong password.
    'password' => '',

    'port'     => '3306',
];
