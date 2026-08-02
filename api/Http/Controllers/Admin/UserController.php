<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Admin;

use Stayio\Core\Controller;
use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\AuditLog;
use Stayio\Models\User;
use Stayio\Services\Auth\JWTService;

/**
 * User and role administration.
 *
 * Two rules run through everything here:
 *
 *   Password and PIN hashes never leave the server. Every response is built
 *   from an explicit column list rather than SELECT *, so adding a column to
 *   `users` cannot silently start leaking it.
 *
 *   An administrator cannot lock themselves out. Disabling your own account,
 *   or moving yourself to a role without user.manage, is refused — recovering
 *   from either needs database access.
 */
final class UserController extends Controller
{
    public function __construct(
        private readonly JWTService $jwt = new JWTService(),
    ) {
    }

    /**
     * GET /api/users[?include_inactive=1]
     */
    public function index(Request $request): Response
    {
        $where = $request->input('include_inactive') === '1' ? '' : ' WHERE u.is_active = 1';

        return $this->collection(DB::select(
            'SELECT u.id, u.username, u.full_name, u.email, u.phone,
                    u.role_id, u.department, u.outlet_id, u.is_active, u.last_login,
                    u.created_at,
                    -- A boolean, never the hash itself.
                    (u.pin_hash IS NOT NULL) AS has_pin,
                    r.name AS role_name,
                    o.name AS outlet_name,
                    (SELECT COUNT(*) FROM refresh_tokens rt
                      WHERE rt.user_id = u.id AND rt.revoked = 0
                        AND rt.expires_at > NOW()) AS active_sessions
               FROM users u
               JOIN roles r          ON r.id = u.role_id
               LEFT JOIN fb_outlets o ON o.id = u.outlet_id'
            . $where
            . ' ORDER BY u.is_active DESC, u.full_name'
        ));
    }

    /**
     * GET /api/roles
     */
    public function roles(Request $request): Response
    {
        $roles = DB::select(
            'SELECT r.*, (SELECT COUNT(*) FROM users u
                           WHERE u.role_id = r.id AND u.is_active = 1) AS user_count
               FROM roles r ORDER BY r.name'
        );

        foreach ($roles as &$role) {
            $decoded = json_decode((string) ($role['permissions'] ?? '[]'), true);
            $role['permissions'] = is_array($decoded) ? $decoded : [];
            $role['is_superuser'] = in_array('*', $role['permissions'], true);
        }
        unset($role);

        return $this->collection($roles);
    }

    /**
     * POST /api/users
     */
    public function store(Request $request): Response
    {
        $input = $this->validate($request, [
            'username'   => 'required|string',
            'password'   => 'required|string',
            'full_name'  => 'required|string',
            'email'      => 'string',
            'phone'      => 'string',
            'role_id'    => 'required|int',
            'department' => 'required|string|in:FRONT_OFFICE,HOUSEKEEPING,F&B,ACCOUNTING,MANAGEMENT,IT',
            'outlet_id'  => 'int',
            'pin'        => 'string',
        ]);

        $this->assertPasswordAcceptable($input['password']);

        if (DB::selectOne('SELECT id FROM users WHERE username = ?', [$input['username']]) !== null) {
            throw HttpException::conflict('That username is already taken.');
        }

        $id = User::create([
            'username'      => $input['username'],
            'password_hash' => password_hash($input['password'], PASSWORD_ARGON2ID),
            'full_name'     => $input['full_name'],
            'email'         => $input['email'] ?? null,
            'phone'         => $input['phone'] ?? null,
            'role_id'       => (int) $input['role_id'],
            'department'    => $input['department'],
            'outlet_id'     => isset($input['outlet_id']) ? (int) $input['outlet_id'] : null,
            'pin_hash'      => isset($input['pin']) && $input['pin'] !== ''
                ? password_hash($input['pin'], PASSWORD_ARGON2ID)
                : null,
            'is_active'     => 1,
        ]);

        // The new values are recorded without the credentials.
        AuditLog::record($this->actorId($request), 'USER_CREATED', 'user', $id, null, [
            'username'   => $input['username'],
            'role_id'    => (int) $input['role_id'],
            'department' => $input['department'],
        ]);

        return Response::item($this->one($id), 201);
    }

    /**
     * PUT /api/users/{id}
     *
     * Handles profile edits, role changes, activation and credential resets.
     */
    public function update(Request $request): Response
    {
        $id      = $this->id($request);
        $actorId = $this->actorId($request);

        $existing = User::findOrFail($id);

        $input = $this->validate($request, [
            'full_name'  => 'string',
            'email'      => 'string',
            'phone'      => 'string',
            'role_id'    => 'int',
            'department' => 'string|in:FRONT_OFFICE,HOUSEKEEPING,F&B,ACCOUNTING,MANAGEMENT,IT',
            'outlet_id'  => 'int',
            'is_active'  => 'int',
            'password'   => 'string',
            'pin'        => 'string',
        ]);

        // Locking yourself out is not recoverable from the UI.
        if ($id === $actorId) {
            if (array_key_exists('is_active', $input) && !$input['is_active']) {
                throw HttpException::conflict('You cannot deactivate your own account.');
            }

            if (isset($input['role_id']) && (int) $input['role_id'] !== (int) $existing['role_id']
                && !$this->roleGrants((int) $input['role_id'], 'user.manage')) {
                throw HttpException::conflict(
                    'That role cannot manage users, and moving yourself to it would '
                    . 'lock you out of administration.'
                );
            }
        }

        // Removing the last administrator has the same effect for everyone.
        if ((isset($input['role_id']) && (int) $input['role_id'] !== (int) $existing['role_id'])
            || (array_key_exists('is_active', $input) && !$input['is_active'])) {
            $this->assertNotLastAdministrator($id);
        }

        $values = array_intersect_key($input, array_flip([
            'full_name', 'email', 'phone', 'role_id', 'department', 'outlet_id', 'is_active',
        ]));

        if (isset($input['password']) && $input['password'] !== '') {
            $this->assertPasswordAcceptable($input['password']);
            $values['password_hash'] = password_hash($input['password'], PASSWORD_ARGON2ID);
        }

        if (array_key_exists('pin', $input)) {
            $values['pin_hash'] = $input['pin'] === ''
                ? null
                : password_hash($input['pin'], PASSWORD_ARGON2ID);
        }

        if ($values !== []) {
            User::updateById($id, $values);
        }

        // A credential or role change must not leave old sessions alive: the
        // access token carries the permission set, so without this a demoted
        // user keeps their old rights until the token expires.
        $credentialsChanged = isset($values['password_hash'])
            || array_key_exists('pin_hash', $values)
            || isset($values['role_id'])
            || (array_key_exists('is_active', $values) && !$values['is_active']);

        if ($credentialsChanged) {
            $this->jwt->revokeAllForUser($id);
        }

        AuditLog::record($actorId, 'USER_UPDATED', 'user', $id, [
            'role_id'   => $existing['role_id'],
            'is_active' => $existing['is_active'],
        ], [
            'changed'          => array_keys($values),
            'sessions_revoked' => $credentialsChanged,
        ]);

        return $this->item($this->one($id));
    }

    /**
     * POST /api/users/{id}/revoke-sessions
     *
     * Sign a user out everywhere — the thing to reach for when a handset walks
     * off the property.
     */
    public function revokeSessions(Request $request): Response
    {
        $id = $this->id($request);

        User::findOrFail($id);
        $this->jwt->revokeAllForUser($id);

        AuditLog::record($this->actorId($request), 'USER_SESSIONS_REVOKED', 'user', $id);

        return $this->ok('All sessions for that user have been ended.');
    }

    // ------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function one(int $id): array
    {
        return DB::selectOne(
            'SELECT u.id, u.username, u.full_name, u.email, u.phone, u.role_id,
                    u.department, u.outlet_id, u.is_active, u.last_login,
                    (u.pin_hash IS NOT NULL) AS has_pin, r.name AS role_name
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.id = ?',
            [$id]
        ) ?? [];
    }

    private function roleGrants(int $roleId, string $permission): bool
    {
        $role = DB::selectOne('SELECT permissions FROM roles WHERE id = ?', [$roleId]);

        if ($role === null) {
            throw HttpException::notFound('Role ' . $roleId);
        }

        $granted = json_decode((string) $role['permissions'], true);

        if (!is_array($granted)) {
            return false;
        }

        return in_array('*', $granted, true) || in_array($permission, $granted, true);
    }

    /**
     * Refuse a change that would leave nobody able to administer the system.
     */
    private function assertNotLastAdministrator(int $userId): void
    {
        if (!$this->roleGrants((int) User::findOrFail($userId)['role_id'], 'user.manage')) {
            return;
        }

        $remaining = DB::selectOne(
            "SELECT COUNT(*) AS total
               FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.is_active = 1
                AND u.id <> ?
                AND (JSON_CONTAINS(r.permissions, '\"*\"')
                     OR JSON_CONTAINS(r.permissions, '\"user.manage\"'))",
            [$userId]
        );

        if ((int) ($remaining['total'] ?? 0) === 0) {
            throw HttpException::conflict(
                'This is the only account that can administer the system. '
                . 'Give another user an administrative role first.'
            );
        }
    }

    /**
     * Minimum viable password policy.
     *
     * Length is the requirement that actually matters; character-class rules
     * mostly push people towards predictable substitutions. Twelve characters
     * with an obvious-passwords check is a better trade than eight with four
     * mandatory classes.
     */
    private function assertPasswordAcceptable(string $password): void
    {
        if (strlen($password) < 12) {
            throw new HttpException('Passwords must be at least 12 characters.', 422);
        }

        $obvious = ['password', '12345678', 'qwerty', 'letmein', 'stayio', 'admin'];
        $lower   = strtolower($password);

        foreach ($obvious as $bad) {
            if (str_contains($lower, $bad)) {
                throw new HttpException(
                    'That password contains something too easily guessed. Choose another.',
                    422
                );
            }
        }
    }
}
