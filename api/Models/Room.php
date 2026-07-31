<?php

declare(strict_types=1);

namespace Stayio\Models;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class Room extends Model
{
    protected static string $table = 'rooms';

    protected static array $fillable = [
        'room_number', 'room_type_id', 'floor_id', 'wing', 'status',
        'housekeeping_status', 'is_smoking', 'is_virtual', 'day_use_max_hours',
        'adjoining_room_id', 'is_active', 'notes',
    ];

    /**
     * Front-office statuses a room can be sold from. A room that is dirty is
     * still sellable — housekeeping just has to reach it before arrival — but
     * one that is out of order or under maintenance is not.
     */
    public const SELLABLE_STATUSES = ['VACANT_CLEAN', 'VACANT_DIRTY', 'INSPECTED'];

    /** Legal front-office statuses, mirroring the ENUM. */
    public const STATUSES = [
        'VACANT_CLEAN', 'VACANT_DIRTY', 'INSPECTED', 'OCCUPIED', 'OOO', 'MAINTENANCE',
    ];

    public const HOUSEKEEPING_STATUSES = ['CLEAN', 'DIRTY', 'INSPECTED', 'CLEANING'];

    /**
     * Rooms with type, floor and the in-house guest where there is one.
     *
     * The reservation join is deliberately scoped to the business date rather
     * than to `status = 'CHECKED_IN'` alone: a stay that has been checked in but
     * whose departure date has passed should not still claim the room.
     *
     * @param array{status?: string, housekeeping_status?: string, room_type_id?: int,
     *              floor_id?: int, search?: string, include_inactive?: bool} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function listing(array $filters = []): array
    {
        $where    = [];
        $bindings = [];

        if (empty($filters['include_inactive'])) {
            $where[] = 'r.is_active = 1';
        }

        if (!empty($filters['status'])) {
            $where[]    = 'r.status = ?';
            $bindings[] = $filters['status'];
        }

        if (!empty($filters['housekeeping_status'])) {
            $where[]    = 'r.housekeeping_status = ?';
            $bindings[] = $filters['housekeeping_status'];
        }

        if (!empty($filters['room_type_id'])) {
            $where[]    = 'r.room_type_id = ?';
            $bindings[] = (int) $filters['room_type_id'];
        }

        if (!empty($filters['floor_id'])) {
            $where[]    = 'r.floor_id = ?';
            $bindings[] = (int) $filters['floor_id'];
        }

        if (!empty($filters['search'])) {
            $where[]    = '(r.room_number LIKE ? OR rt.name LIKE ?)';
            $term       = '%' . $filters['search'] . '%';
            $bindings[] = $term;
            $bindings[] = $term;
        }

        $clause       = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $businessDate = SystemConfig::businessDate();

        // The business date is bound twice at the front, for the reservation
        // sub-join in the SELECT list.
        return DB::select(
            "SELECT
                 r.*,
                 rt.code                AS room_type_code,
                 rt.name                AS room_type_name,
                 rt.base_rate,
                 rt.max_capacity,
                 f.floor_number,
                 f.name                 AS floor_name,
                 b.name                 AS building_name,
                 adj.room_number        AS adjoining_room_number,
                 res.id                 AS reservation_id,
                 res.reservation_code,
                 res.check_out          AS departure_date,
                 TRIM(CONCAT(COALESCE(g.first_name, ''), ' ', COALESCE(g.last_name, ''))) AS guest_name,
                 g.vip_level
             FROM rooms r
             JOIN room_types rt        ON rt.id = r.room_type_id
             LEFT JOIN floors f        ON f.id = r.floor_id
             LEFT JOIN buildings b     ON b.id = f.building_id
             LEFT JOIN rooms adj       ON adj.id = r.adjoining_room_id
             LEFT JOIN reservation_rooms rr ON rr.room_id = r.id
             LEFT JOIN reservations res ON res.id = rr.reservation_id
                                       AND res.status = 'CHECKED_IN'
                                       AND ? >= res.check_in
                                       AND ? <  res.check_out
             LEFT JOIN guests g        ON g.id = res.guest_id
             {$clause}
             ORDER BY f.floor_number, r.room_number",
            array_merge([$businessDate, $businessDate], $bindings)
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function detail(int $id): ?array
    {
        return DB::selectOne(
            'SELECT r.*, rt.code AS room_type_code, rt.name AS room_type_name,
                    rt.base_rate, rt.max_capacity, f.floor_number, b.name AS building_name
               FROM rooms r
               JOIN room_types rt    ON rt.id = r.room_type_id
               LEFT JOIN floors f    ON f.id = r.floor_id
               LEFT JOIN buildings b ON b.id = f.building_id
              WHERE r.id = ?',
            [$id]
        );
    }

    /**
     * Counts by front-office status, for the dashboard tiles.
     *
     * Every status is present in the result even at zero, so the UI does not
     * have to guess whether a missing key means none or means broken.
     *
     * @return array<string, int>
     */
    public static function statusCounts(): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);

        foreach (DB::select(
            'SELECT status, COUNT(*) AS total FROM rooms WHERE is_active = 1 GROUP BY status'
        ) as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        $counts['TOTAL']    = array_sum($counts);
        $counts['SELLABLE'] = $counts['VACANT_CLEAN'] + $counts['VACANT_DIRTY'] + $counts['INSPECTED'];

        // Occupancy against sellable inventory, which excludes OOO and
        // maintenance — the figure a manager actually wants.
        $sellableTotal = $counts['TOTAL'] - $counts['OOO'] - $counts['MAINTENANCE'];

        $counts['OCCUPANCY_PCT'] = $sellableTotal > 0
            ? round(($counts['OCCUPIED'] / $sellableTotal) * 100, 1)
            : 0.0;

        return $counts;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function types(): array
    {
        return DB::select(
            'SELECT rt.*,
                    (SELECT COUNT(*) FROM rooms r
                      WHERE r.room_type_id = rt.id AND r.is_active = 1) AS room_count
               FROM room_types rt
              WHERE rt.is_active = 1
              ORDER BY rt.base_rate'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function floors(): array
    {
        return DB::select(
            'SELECT f.*, b.name AS building_name, b.code AS building_code,
                    (SELECT COUNT(*) FROM rooms r WHERE r.floor_id = f.id AND r.is_active = 1) AS room_count
               FROM floors f
               JOIN buildings b ON b.id = f.building_id
              WHERE b.is_active = 1
              ORDER BY b.name, f.floor_number'
        );
    }

    /**
     * Is this room currently occupied by an in-house reservation?
     *
     * Used to refuse a status change that would strand a guest.
     */
    public static function hasInHouseGuest(int $roomId): bool
    {
        $businessDate = SystemConfig::businessDate();

        $row = DB::selectOne(
            "SELECT 1 AS occupied
               FROM reservation_rooms rr
               JOIN reservations res ON res.id = rr.reservation_id
              WHERE rr.room_id = ?
                AND res.status = 'CHECKED_IN'
                AND ? >= res.check_in
                AND ? <  res.check_out
              LIMIT 1",
            [$roomId, $businessDate, $businessDate]
        );

        return $row !== null;
    }
}
