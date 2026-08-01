<?php
/**
 * Single sign-on bridge: Stayio JWT -> Protech POS PHP session.
 *
 * The two halves of the system authenticate differently. Stayio issues
 * stateless JWTs; the POS and the care2x function libraries it inherits read
 * $_SESSION and gate admin actions on $_SESSION['userGroup']. Rather than
 * rewrite several thousand lines of legacy call sites, or make staff sign in
 * twice, this endpoint accepts a Stayio access token, verifies it with Stayio's
 * own JWTService, and populates exactly the session keys api/auth.php would
 * have set.
 *
 * It deliberately does NOT consult user_list or POS passwords. The Stayio token
 * is the only credential; a POS account is not required, and the MD5 password
 * hashes in user_list are never involved in this path.
 *
 *   POST pos/api/sso.php
 *   Authorization: Bearer <stayio access token>
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');

// Stayio's bootstrap provides the PSR-4 autoloader and config(). Loaded before
// the POS connection so that if Stayio also defines helpers, its definitions
// win — the POS side only needs $_SESSION populated.
require_once __DIR__ . '/../../api/bootstrap.php';

use Stayio\Core\Exceptions\HttpException;
use Stayio\Services\Auth\JWTService;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Pull the bearer token from the request.
 *
 * Apache strips Authorization from FPM unless CGIPassAuth is on, so the
 * redirect variant is checked too. A token may also be posted in the body,
 * which is what the Ext client does — Ext.Ajax sets the header, but a form
 * post from the mobile PWA cannot always.
 */
function stayio_pos_token(): string
{
    $header = (string) (
        $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? ''
    );

    if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $m) === 1) {
        return $m[1];
    }

    $posted = $_POST['access_token'] ?? $_REQUEST['access_token'] ?? '';

    return is_string($posted) ? $posted : '';
}

/**
 * Map Stayio permissions onto the POS user group.
 *
 * The POS treats userGroup '1' as administrator — that is what allows stock
 * adjustments, user management and forced session closes. Anything else is a
 * normal operator. Mapping from permissions rather than from role names keeps
 * this working when roles are renamed.
 *
 * @param array<int, string> $permissions
 */
function stayio_pos_user_group(array $permissions): string
{
    $adminGrants = ['*', 'user.manage', 'inventory.manage', 'fb.manage'];

    foreach ($adminGrants as $grant) {
        if (in_array($grant, $permissions, true)) {
            return '1';
        }
    }

    return '2';
}

try {
    $token = stayio_pos_token();

    if ($token === '') {
        http_response_code(401);
        echo json_encode(['failure' => true, 'Error' => 'No Stayio token supplied.']);
        exit;
    }

    $claims = (new JWTService())->verifyAccessToken($token);

    $permissions = is_array($claims['permissions'] ?? null) ? $claims['permissions'] : [];

    // The POS must not be reachable by any authenticated user.
    //
    // 'inventory.view' is deliberately NOT sufficient. The Housekeeping Manager
    // holds it — legitimately, for linen and guest amenities — but that is no
    // reason to hand them the till, the cashbook and the general ledger. Stock
    // visibility for housekeeping belongs in Stayio's own inventory module.
    $mayUsePos = false;

    foreach (['*', 'pos.order', 'fb.view', 'fb.manage'] as $grant) {
        if (in_array($grant, $permissions, true)) {
            $mayUsePos = true;
            break;
        }
    }

    if (!$mayUsePos) {
        http_response_code(403);
        echo json_encode([
            'failure' => true,
            'Error'   => 'Your role does not include point of sale access.',
        ]);
        exit;
    }

    $username = (string) ($claims['name'] ?? ('user' . ($claims['sub'] ?? '')));
    $userGroup = stayio_pos_user_group($permissions);

    // Exactly the keys api/auth.php sets, so every POS endpoint and every
    // inherited care2x function sees a session it recognises.
    $_SESSION['logged']              = 'Signed True';
    $_SESSION['sess_login_userid']   = $username;
    $_SESSION['sess_login_username'] = $username;
    $_SESSION['userGroup']           = $userGroup;
    $_SESSION['clinics']             = '';
    $_SESSION['session_emp_name']    = $username;

    // Retained so the bridge can be audited, and so a POS endpoint could tie an
    // action back to the Stayio account that performed it.
    $_SESSION['stayio_user_id']      = (int) ($claims['sub'] ?? 0);
    $_SESSION['stayio_permissions']  = $permissions;
    $_SESSION['stayio_department']   = $claims['department'] ?? null;
    $_SESSION['stayio_outlet_id']    = $claims['outlet_id'] ?? null;

    echo json_encode([
        'success'    => true,
        'username'   => $username,
        'empName'    => $username,
        'userGroup'  => $userGroup,
        'clinics'    => '',
        'is_admin'   => $userGroup === '1',
        'department' => $claims['department'] ?? null,
    ]);
} catch (HttpException $e) {
    http_response_code($e->getStatus());
    echo json_encode(['failure' => true, 'Error' => $e->getMessage()] + $e->getExtra());
} catch (Throwable $e) {
    error_log('[stayio] POS SSO failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['failure' => true, 'Error' => 'Sign-on bridge failed.']);
}
