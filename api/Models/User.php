<?php

declare(strict_types=1);

namespace Stayio\Models;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class User extends Model
{
    protected static string $table = 'users';

    protected static array $fillable = [
        'username', 'password_hash', 'full_name', 'email', 'phone',
        'role_id', 'department', 'outlet_id', 'pin_hash', 'is_active',
    ];

    /**
     * Find an active user by username, with their role's permissions.
     *
     * Returns null for a disabled account as well as a missing one, so the
     * caller cannot accidentally treat "suspended" as "valid".
     *
     * @return array<string, mixed>|null
     */
    public static function findActiveByUsername(string $username): ?array
    {
        return DB::selectOne(
            'SELECT u.*, r.name AS role_name, r.permissions
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.username = ? AND u.is_active = 1',
            [$username]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findActiveById(int $id): ?array
    {
        return DB::selectOne(
            'SELECT u.*, r.name AS role_name, r.permissions
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.id = ? AND u.is_active = 1',
            [$id]
        );
    }

    /**
     * Active users holding a PIN, for the POS/KDS terminal login. Only the
     * hash is compared, so the list is short and verification is local.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function withPins(): array
    {
        return DB::select(
            'SELECT u.id, u.username, u.full_name, u.pin_hash, u.department, u.outlet_id,
                    r.name AS role_name, r.permissions
               FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.is_active = 1 AND u.pin_hash IS NOT NULL'
        );
    }

    public static function touchLastLogin(int $id): void
    {
        DB::statement('UPDATE users SET last_login = NOW() WHERE id = ?', [$id]);
    }

    /**
     * Decode the role's permission array.
     *
     * The column is JSON; a malformed value yields an empty set rather than an
     * exception, so one bad row cannot lock everybody out — it just denies that
     * role everything, which is the safe direction to fail.
     *
     * @param array<string, mixed> $user Row from one of the finders above.
     * @return array<int, string>
     */
    public static function permissions(array $user): array
    {
        $decoded = json_decode((string) ($user['permissions'] ?? '[]'), true);

        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_filter($decoded, 'is_string'));
    }

    /**
     * The claim set embedded in an access token.
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public static function tokenClaims(array $user): array
    {
        return [
            'permissions' => self::permissions($user),
            'department'  => $user['department'] ?? null,
            'outlet_id'   => isset($user['outlet_id']) ? (int) $user['outlet_id'] : null,
            'name'        => $user['full_name'] ?? $user['username'] ?? null,
        ];
    }

    /**
     * The user representation returned to the client on login.
     *
     * Explicitly whitelisted: password_hash and pin_hash live on the same row
     * and must never reach the browser.
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public static function publicProfile(array $user): array
    {
        return [
            'id'          => (int) $user['id'],
            'username'    => $user['username'],
            'name'        => $user['full_name'] ?? $user['username'],
            'email'       => $user['email'] ?? null,
            'department'  => $user['department'] ?? null,
            'outlet_id'   => isset($user['outlet_id']) ? (int) $user['outlet_id'] : null,
            'role'        => $user['role_name'] ?? null,
            'permissions' => self::permissions($user),
        ];
    }
}
