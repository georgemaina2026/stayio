<?php
/**
 * Autoloading, configuration and error handling.
 *
 * No Composer: a PSR-4 autoloader mapping the `Stayio\` namespace onto this
 * directory is all the project needs, and it keeps deployment to a file copy.
 */

declare(strict_types=1);

define('API_ROOT', __DIR__);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Stayio\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path     = API_ROOT . '/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

/**
 * Read a config value with dot notation: config('database.host').
 */
function config(string $key, mixed $default = null): mixed
{
    static $loaded = [];

    [$file, $path] = array_pad(explode('.', $key, 2), 2, null);

    if (!isset($loaded[$file])) {
        $configFile = API_ROOT . '/config/' . $file . '.php';
        $values     = is_file($configFile) ? require $configFile : [];

        /*
         * config/local.php overrides the defaults above, per file.
         *
         * The defaults read getenv(), which is right for a machine where the
         * environment can be set — a systemd unit, a container, a shell. Shared
         * hosting is not that: cPanel gives PHP no environment, so every
         * getenv() returns false and the application would quietly fall back to
         * its development database credentials and, worse, its development JWT
         * secret. A file is the one mechanism available everywhere.
         *
         * Shape mirrors the config directory:
         *
         *     return [
         *         'database' => ['database' => 'cpuser_stayio', ...],
         *         'jwt'      => ['secret' => '<64 random chars>'],
         *     ];
         *
         * It is gitignored. See config/local.example.php.
         */
        $localFile = API_ROOT . '/config/local.php';

        if (is_file($localFile)) {
            static $local = null;

            if ($local === null) {
                $local = require $localFile;
                $local = is_array($local) ? $local : [];
            }

            if (isset($local[$file]) && is_array($local[$file])) {
                // Shallow merge: every config file here is one flat level, and
                // a recursive merge would concatenate the PDO options array
                // rather than replace it.
                $values = array_replace($values, $local[$file]);
            }
        }

        $loaded[$file] = $values;
    }

    if ($path === null) {
        return $loaded[$file];
    }

    $value = $loaded[$file];

    foreach (explode('.', $path) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }

    return $value;
}

// Errors are never printed: a stray warning ahead of the JSON body corrupts
// the response. They are raised as exceptions and rendered by the Handler.
ini_set('display_errors', '0');
error_reporting(E_ALL);

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

date_default_timezone_set(config('app.timezone', 'Africa/Nairobi'));
