<?php

declare(strict_types=1);

namespace Stayio\Models\KDS;

use Stayio\Core\Model;

final class KDSAuditLog extends Model
{
    protected static string $table = 'kds_audit_log';

    protected static array $fillable = [
        'kds_ticket_id', 'action', 'action_by', 'old_status', 'new_status',
    ];

    /**
     * @param string $action One of the kds_audit_log.action enum values.
     */
    public static function record(
        int $ticketId,
        string $action,
        string $actor,
        ?string $from = null,
        ?string $to = null
    ): void {
        self::create([
            'kds_ticket_id' => $ticketId,
            'action'        => $action,
            'action_by'     => $actor,
            'old_status'    => $from,
            'new_status'    => $to,
        ]);
    }
}
