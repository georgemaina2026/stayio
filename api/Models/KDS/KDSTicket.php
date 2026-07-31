<?php

declare(strict_types=1);

namespace Stayio\Models\KDS;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class KDSTicket extends Model
{
    protected static string $table = 'kds_tickets';

    protected static array $fillable = [
        'fb_order_id', 'station_id', 'ticket_number', 'source_type',
        'table_number', 'room_number', 'guest_name', 'server_name',
        'priority', 'status', 'item_count',
        'started_at', 'ready_at', 'served_at',
    ];

    /** Statuses a ticket is considered live at, in kitchen order. */
    public const ACTIVE = ['NEW', 'PREPARING', 'READY'];

    /**
     * Next sequential ticket number for a station, e.g. 'K-042'.
     *
     * Numbers restart daily so the kitchen never sees a five-digit ticket.
     */
    public static function nextNumber(int $stationId): string
    {
        $row = DB::selectOne(
            'SELECT COUNT(*) AS used
             FROM kds_tickets
             WHERE station_id = ? AND DATE(created_at) = CURDATE()',
            [$stationId]
        );

        return sprintf('K-%03d', ((int) ($row['used'] ?? 0)) + 1);
    }

    /**
     * Live tickets for a station, oldest first within priority band, with the
     * items nested and the two elapsed clocks the KDS colours cells by.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function activeForStation(?int $stationId): array
    {
        $bindings = [];
        $filter   = '';

        if ($stationId !== null) {
            $filter = ' AND kt.station_id = ?';
            $bindings[] = $stationId;
        }

        return DB::select(
            "SELECT
                 kt.*,
                 ks.name            AS station_name,
                 ks.target_minutes,
                 ks.warning_minutes,
                 ks.critical_minutes,
                 TIMESTAMPDIFF(MINUTE, kt.created_at, NOW()) AS elapsed_minutes,
                 TIMESTAMPDIFF(MINUTE, kt.started_at, NOW()) AS cooking_minutes
             FROM kds_tickets kt
             JOIN kds_stations ks ON ks.id = kt.station_id
             WHERE kt.status IN ('NEW','PREPARING','READY'){$filter}
             ORDER BY
                 FIELD(kt.priority, 'ALLERGY','RUSH','VIP','NORMAL'),
                 kt.created_at ASC",
            $bindings
        );
    }

    public static function withItems(int $ticketId): ?array
    {
        $ticket = self::find($ticketId);

        if ($ticket === null) {
            return null;
        }

        $ticket['items'] = KDSTicketItem::forTicket($ticketId);

        return $ticket;
    }
}
