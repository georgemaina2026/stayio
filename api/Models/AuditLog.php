<?php

declare(strict_types=1);

namespace Stayio\Models;

use Stayio\Core\DB;
use Stayio\Core\Model;
use Stayio\Support\ClientIp;

/**
 * Append-only audit trail. Nothing here updates or deletes.
 */
final class AuditLog extends Model
{
    protected static string $table = 'audit_logs';

    /**
     * Record an action.
     *
     * Deliberately swallows its own failures: an audit write must never be the
     * reason a check-in or a payment fails. The loss is logged to the error log
     * so it is still discoverable.
     *
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    public static function record(
        ?int $userId,
        string $action,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $old = null,
        ?array $new = null,
    ): void {
        try {
            DB::insert('audit_logs', [
                'user_id'     => $userId,
                'action'      => $action,
                'entity_type' => $entityType,
                'entity_id'   => $entityId,
                'old_values'  => $old === null ? null : json_encode($old),
                'new_values'  => $new === null ? null : json_encode($new),
                'ip_address'  => ClientIp::resolve(),
                'user_agent'  => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]);
        } catch (\Throwable $e) {
            error_log('[stayio] audit write failed: ' . $e->getMessage() . ' — action was: ' . $action);
        }
    }

    /**
     * Recent entries, newest first, optionally narrowed to one entity.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recent(
        ?string $entityType = null,
        ?int $entityId = null,
        int $limit = 100,
        int $offset = 0,
    ): array {
        $where    = [];
        $bindings = [];

        if ($entityType !== null) {
            $where[]    = 'a.entity_type = ?';
            $bindings[] = $entityType;
        }

        if ($entityId !== null) {
            $where[]    = 'a.entity_id = ?';
            $bindings[] = $entityId;
        }

        $clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        // LIMIT/OFFSET are cast to int and interpolated because MySQL will not
        // accept them as bound parameters with emulated prepares disabled.
        return DB::select(
            'SELECT a.*, u.username, u.full_name
               FROM audit_logs a
               LEFT JOIN users u ON u.id = a.user_id'
            . $clause
            . ' ORDER BY a.id DESC LIMIT ' . max(1, min($limit, 500))
            . ' OFFSET ' . max(0, $offset),
            $bindings
        );
    }

    public static function countAll(?string $entityType = null, ?int $entityId = null): int
    {
        $where    = [];
        $bindings = [];

        if ($entityType !== null) {
            $where[]    = 'entity_type = ?';
            $bindings[] = $entityType;
        }

        if ($entityId !== null) {
            $where[]    = 'entity_id = ?';
            $bindings[] = $entityId;
        }

        $clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $row = DB::selectOne('SELECT COUNT(*) AS total FROM audit_logs' . $clause, $bindings);

        return (int) ($row['total'] ?? 0);
    }
}
