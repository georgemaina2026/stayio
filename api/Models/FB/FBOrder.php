<?php

declare(strict_types=1);

namespace Stayio\Models\FB;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class FBOrder extends Model
{
    protected static string $table = 'fb_orders';

    protected static array $fillable = [
        'outlet_id', 'order_type', 'room_id', 'reservation_id',
        'table_number', 'guest_name', 'status', 'subtotal', 'tax_total', 'total',
    ];

    /**
     * Order lines joined to the menu item and its primary KDS station.
     *
     * The station comes from menu_item_stations, not a column on menu_items —
     * an item can be routed to more than one station (a copy to Expo).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function itemsWithStations(int $orderId): array
    {
        return DB::select(
            'SELECT
                 oi.id,
                 oi.menu_item_id,
                 oi.quantity,
                 oi.special_instructions,
                 mi.name          AS menu_item_name,
                 mi.price,
                 mis.station_id,
                 mis.is_primary
             FROM fb_order_items oi
             JOIN menu_items mi           ON mi.id = oi.menu_item_id
             LEFT JOIN menu_item_stations mis ON mis.menu_item_id = mi.id
             WHERE oi.order_id = ?
             ORDER BY mis.station_id, oi.id',
            [$orderId]
        );
    }

    /**
     * Room number for a room-service order, if any.
     */
    public static function roomNumber(?int $roomId): ?string
    {
        if ($roomId === null) {
            return null;
        }

        $row = DB::selectOne('SELECT room_number FROM rooms WHERE id = ?', [$roomId]);

        return $row['room_number'] ?? null;
    }
}
