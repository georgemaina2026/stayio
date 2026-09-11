<?php
/**
 * Set or rotate account credentials.
 *
 *     php tools/set-password.php admin --random
 *     php tools/set-password.php admin --password=SECRET --pin=random
 *     php tools/set-password.php --all --random
 *     php tools/set-password.php --all --random --sql
 *
 * Exists because sql/02_seed.sql deliberately ships accounts whose passwords
 * nobody knows: it is a published file, so any credential written into it is a
 * published credential. Something has to set the real ones, and rotating is
 * the same operation as assigning them the first time.
 *
 * --sql prints UPDATE statements instead of applying them, for cPanel and
 * other hosts offering phpMyAdmin but no shell. It needs no database
 * connection, so it can be run anywhere and the output pasted in.
 *
 * Generated passwords are written to credentials.local.txt, which is
 * gitignored: a generated password nobody recorded is an account nobody can
 * use.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/api/bootstrap.php';

use Stayio\Core\DB;

/**
 * Every account, read from the database.
 *
 * Not a hardcoded list. One was tried first and immediately drifted from the
 * seed — it named seven of the eight accounts, so `--all` quietly skipped
 * `nkuria`, which holds both a published password hash and a PIN. A rotation
 * that misses an account is worse than no rotation, because it reports
 * success.
 *
 * @return string[]
 */
function allUsernames(): array
{
    $rows = DB::select('SELECT username FROM users ORDER BY id');

    return array_map(static fn (array $r): string => (string) $r['username'], $rows);
}

/**
 * A password strong enough that publishing its hash costs nothing.
 *
 * Ambiguous glyphs are left out. These get read off a screen and typed in by
 * someone standing at a POS terminal, and a password that cannot be
 * transcribed reliably is one that gets replaced with a weak one.
 */
function generatePassword(int $length = 20): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $out      = '';

    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }

    return $out;
}

function generatePin(int $length = 6): string
{
    $out = '';

    for ($i = 0; $i < $length; $i++) {
        $out .= (string) random_int(0, 9);
    }

    return $out;
}

/**
 * Argon2id, matching what the API verifies against.
 *
 * Explicitly not PASSWORD_DEFAULT: that is bcrypt today and would change under
 * a PHP upgrade, silently splitting the hashes in one users table across two
 * algorithms.
 */
function hashSecret(string $plain): string
{
    if (!defined('PASSWORD_ARGON2ID')) {
        fwrite(STDERR, 'This PHP build has no Argon2id support, which the API requires.' . PHP_EOL);
        fwrite(STDERR, 'Run this tool where it is available and apply the output with --sql.' . PHP_EOL);
        exit(1);
    }

    return password_hash($plain, PASSWORD_ARGON2ID, [
        'memory_cost' => 65536,
        'time_cost'   => 4,
        'threads'     => 1,
    ]);
}

/**
 * Quote a value for --sql without a database connection.
 *
 * Validated against a whitelist rather than escaped: the only things quoted
 * here are usernames and Argon2id hashes, both of which have a known shape, so
 * anything outside it is a bug or an attempt and should stop the run rather
 * than be escaped and passed along.
 */
function sqlLiteral(string $value, string $pattern, string $what): string
{
    if (preg_match($pattern, $value) !== 1) {
        fwrite(STDERR, 'Refusing to build SQL for an unexpected ' . $what . '.' . PHP_EOL);
        exit(1);
    }

    return "'" . $value . "'";
}

// --- Arguments --------------------------------------------------------------

$targets = [];
$options = ['random' => false, 'sql' => false, 'password' => null, 'pin' => null, 'all' => false];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--random') {
        $options['random'] = true;
    } elseif ($arg === '--sql') {
        $options['sql'] = true;
    } elseif ($arg === '--all') {
        $options['all'] = true;
    } elseif (str_starts_with($arg, '--password=')) {
        $options['password'] = substr($arg, strlen('--password='));
    } elseif (str_starts_with($arg, '--pin=')) {
        $options['pin'] = substr($arg, strlen('--pin='));
    } elseif (str_starts_with($arg, '--')) {
        fwrite(STDERR, 'Unknown option: ' . $arg . PHP_EOL);
        exit(1);
    } else {
        $targets[] = $arg;
    }
}

if ($options['all']) {
    // Needs the database even for --sql: the point of --all is that the list
    // comes from the accounts that exist, not from an assumption here.
    $targets = allUsernames();

    if ($targets === []) {
        fwrite(STDERR, 'No accounts found. Import sql/02_seed.sql first.' . PHP_EOL);
        exit(1);
    }
}

if ($targets === []) {
    fwrite(STDERR, 'Usage: php tools/set-password.php <username|--all> [--random]' . PHP_EOL);
    fwrite(STDERR, '       [--password=SECRET] [--pin=DIGITS|random] [--sql]' . PHP_EOL);
    exit(1);
}

// A PIN alone is a valid request: enabling terminal sign-in should not force a
// password change, and making it do so means every PIN issued also invalidates
// a password someone had already written down.
$pinOnly = $options['pin'] !== null && !$options['random'] && $options['password'] === null;

if (!$options['random'] && $options['password'] === null && !$pinOnly) {
    fwrite(STDERR, 'Give --random, --password=SECRET, or --pin to set a PIN only.' . PHP_EOL);
    exit(1);
}

/*
 * Both together is a contradiction, and silence about it is worse than the
 * contradiction: --password quietly won, so someone who wrote both got the
 * literal they typed while believing they had asked for a generated one.
 */
if ($options['random'] && $options['password'] !== null) {
    fwrite(STDERR, '--random and --password are alternatives; give one.' . PHP_EOL);
    fwrite(STDERR, '  --random           generate a strong password' . PHP_EOL);
    fwrite(STDERR, '  --password=SECRET  use exactly this one' . PHP_EOL);
    exit(1);
}

if (count($targets) > 1 && $options['password'] !== null) {
    // Otherwise every account ends up sharing one password, which is worse
    // than the published seed being replaced.
    fwrite(STDERR, '--password sets one account. Use --random for several.' . PHP_EOL);
    exit(1);
}

// --- Apply ------------------------------------------------------------------

$results    = [];
$statements = [];

foreach ($targets as $username) {
    if (!$options['sql'] && DB::selectOne('SELECT id FROM users WHERE username = ?', [$username]) === null) {
        fwrite(STDERR, 'No such user: ' . $username . PHP_EOL);
        exit(1);
    }

    $password = null;
    $hash     = null;

    if (!$pinOnly) {
        $password = $options['password'] ?? generatePassword();
        $hash     = hashSecret($password);
    }

    // A PIN is touched only when asked for. Most accounts should not have one,
    // and issuing them silently would widen the terminal login surface.
    $pin     = null;
    $pinHash = null;

    if ($options['pin'] !== null) {
        $pin     = $options['pin'] === 'random' ? generatePin() : $options['pin'];
        $pinHash = hashSecret($pin);
    }

    if ($options['sql']) {
        $hashPattern = '/^[A-Za-z0-9$+\/.=,]+$/';
        $assignments = [];

        if ($hash !== null) {
            $assignments[] = 'password_hash = ' . sqlLiteral($hash, $hashPattern, 'password hash');
        }

        if ($pinHash !== null) {
            $assignments[] = 'pin_hash = ' . sqlLiteral($pinHash, $hashPattern, 'PIN hash');
        }

        $statements[] = 'UPDATE users SET ' . implode(', ', $assignments)
            . ' WHERE username = ' . sqlLiteral($username, '/^[a-z0-9_]+$/', 'username') . ';';
    } else {
        // Named placeholder, not positional: DB::update merges these bindings
        // with its own :set_* parameters and PDO refuses a mixture.
        $where = ['where_username' => $username];

        if ($hash !== null) {
            DB::update('users', ['password_hash' => $hash], 'username = :where_username', $where);
        }

        if ($pinHash !== null) {
            DB::update('users', ['pin_hash' => $pinHash], 'username = :where_username', $where);
        }

        // Any session issued against the old credential has to go, or a
        // rotation prompted by a leak leaves the leaked access in place.
        DB::statement(
            'DELETE rt FROM refresh_tokens rt
               JOIN users u ON u.id = rt.user_id
              WHERE u.username = ?',
            [$username]
        );
    }

    $results[] = ['username' => $username, 'password' => $password, 'pin' => $pin];
}

// --- Report -----------------------------------------------------------------

$lines = ['Stayio credentials - generated ' . date('Y-m-d H:i:s'), ''];

foreach ($results as $r) {
    $line = str_pad($r['username'], 10) . ' '
        . ($r['password'] ?? '(password unchanged)');

    if ($r['pin'] !== null) {
        $line .= '   PIN ' . $r['pin'];
    }

    $lines[] = $line;
}

$lines[] = '';
$lines[] = $options['sql']
    ? 'Not applied. Run the statements below against the database.'
    : 'Applied. Existing sessions for these accounts were revoked.';

$report = implode(PHP_EOL, $lines) . PHP_EOL;

fwrite(STDOUT, PHP_EOL . $report);

if ($statements !== []) {
    fwrite(STDOUT, PHP_EOL . implode(PHP_EOL, $statements) . PHP_EOL);
}

/*
 * Appended, not overwritten.
 *
 * Overwriting cost a set of credentials the first time this was used: rotating
 * three accounts one at a time left the file describing only the third, and a
 * generated password that was not recorded is an account nobody can sign in
 * to. The file is a log of rotations, so the most recent entry for an account
 * is its current password.
 */
$target = dirname(__DIR__) . '/credentials.local.txt';
$exists = is_file($target);

if (file_put_contents($target, ($exists ? PHP_EOL . str_repeat('-', 56) . PHP_EOL : '') . $report, FILE_APPEND) !== false) {
    chmod($target, 0600);

    fwrite(STDOUT, PHP_EOL . ($exists ? 'Appended to ' : 'Written to ') . $target
        . ' (gitignored).' . PHP_EOL);
}

exit(0);
