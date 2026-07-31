<?php

declare(strict_types=1);

namespace Stayio\Models\KDS;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class KDSTicketItem extends Model
{
    protected static string $table = 'kds_ticket_items';

    protected static array $fillable = [
        'kds_ticket_id', 'fb_order_item_id', 'menu_item_name', 'quantity',
        'special_instructions', 'course', 'status', 'started_at', 'ready_at',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function forTicket(int $ticketId, bool $includeVoided = false): array
    {
        $sql = 'SELECT * FROM kds_ticket_items WHERE kds_ticket_id = ?';

        if (!$includeVoided) {
            $sql .= " AND status <> 'VOIDED'";
        }

        return DB::select($sql . " ORDER BY FIELD(course,'STARTER','MAIN','DESSERT','BEVERAGE'), id", [$ticketId]);
    }

    /**
     * Item counts by status for a ticket, ignoring voided lines. Used to decide
     * whether an item transition should roll the parent ticket forward.
     *
     * @return array{total: int, ready: int, preparing: int}
     */
    public static function statusTally(int $ticketId): array
    {
        $row = DB::selectOne(
            "SELECT
                 COUNT(*)                                              AS total,
                 SUM(CASE WHEN status = 'READY'     THEN 1 ELSE 0 END) AS ready,
                 SUM(CASE WHEN status = 'PREPARING' THEN 1 ELSE 0 END) AS preparing
             FROM kds_ticket_items
             WHERE kds_ticket_id = ? AND status <> 'VOIDED'",
            [$ticketId]
        );

        return [
            'total'     => (int) ($row['total'] ?? 0),
            'ready'     => (int) ($row['ready'] ?? 0),
            'preparing' => (int) ($row['preparing'] ?? 0),
        ];
    }
}
