<?php

declare(strict_types=1);

namespace Stayio\Models;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class Reservation extends Model
{
    protected static string $table = 'reservations';

    protected static array $fillable = [
        'reservation_code', 'guest_id', 'booking_source', 'ota_reference', 'status',
        'check_in', 'check_out', 'checked_in_at', 'checked_out_at',
        'num_adults', 'num_children', 'total_amount', 'deposit_amount',
        'cancellation_policy', 'cancelled_at', 'cancellation_reason',
        'special_requests', 'created_by',
    ];

    /** Statuses that still hold inventory. A cancelled or departed stay does not. */
    public const OCCUPYING = ['TENTATIVE', 'CONFIRMED', 'CHECKED_IN'];

    /**
     * @param array{status?: string, from?: string, to?: string, search?: string} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function listing(array $filters = [], int $limit = 200): array
    {
        $where    = [];
        $bindings = [];

        if (!empty($filters['status'])) {
            $where[]    = 'res.status = ?';
            $bindings[] = $filters['status'];
        }

        // Overlap test, not containment: a stay spanning the window should
        // appear even if it neither starts nor ends inside it.
        if (!empty($filters['from']) && !empty($filters['to'])) {
            $where[]    = 'res.check_in < ? AND res.check_out > ?';
            $bindings[] = $filters['to'];
            $bindings[] = $filters['from'];
        }

        if (!empty($filters['search'])) {
            $like       = '%' . $filters['search'] . '%';
            $where[]    = "(res.reservation_code LIKE ?
                            OR CONCAT(g.first_name,' ',g.last_name) LIKE ?
                            OR g.phone LIKE ?
                            OR res.ota_reference LIKE ?)";
            $bindings   = array_merge($bindings, [$like, $like, $like, $like]);
        }

        $clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        return DB::select(
            "SELECT " . self::selectColumns() . "
               FROM reservations res
               JOIN guests g ON g.id = res.guest_id
               {$clause}
              ORDER BY res.check_in DESC, res.id DESC
              LIMIT " . max(1, min($limit, 500)),
            $bindings
        );
    }

    /**
     * The columns every reservation listing returns.
     *
     * Rooms and folio are aggregated as subqueries rather than joins: a
     * multi-room booking would otherwise repeat the reservation once per room
     * and inflate every count built on top of it.
     */
    private static function selectColumns(): string
    {
        return "res.*,
                TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name,
                g.email, g.phone, g.nationality, g.vip_level,
                DATEDIFF(res.check_out, res.check_in) AS nights,
                (SELECT GROUP_CONCAT(rm.room_number ORDER BY rm.room_number)
                   FROM reservation_rooms rr
                   JOIN rooms rm ON rm.id = rr.room_id
                  WHERE rr.reservation_id = res.id) AS room_numbers,
                (SELECT COUNT(*) FROM reservation_rooms rr WHERE rr.reservation_id = res.id) AS room_count,
                (SELECT COUNT(*) FROM reservation_rooms rr
                  WHERE rr.reservation_id = res.id AND rr.room_id IS NULL) AS unassigned_rooms,
                (SELECT f.id FROM folios f
                  WHERE f.reservation_id = res.id AND f.status = 'OPEN' LIMIT 1) AS folio_id,
                (SELECT f.balance FROM folios f
                  WHERE f.reservation_id = res.id AND f.status = 'OPEN' LIMIT 1) AS folio_balance";
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function detail(int $id): ?array
    {
        $reservation = DB::selectOne(
            "SELECT " . self::selectColumns() . "
               FROM reservations res
               JOIN guests g ON g.id = res.guest_id
              WHERE res.id = ?",
            [$id]
        );

        if ($reservation === null) {
            return null;
        }

        $reservation['rooms'] = DB::select(
            "SELECT rr.*, rm.room_number, rm.status AS room_status, rm.housekeeping_status,
                    rt.code AS room_type_code, rt.name AS room_type_name,
                    rp.code AS rate_plan_code, rp.name AS rate_plan_name
               FROM reservation_rooms rr
               JOIN room_types rt      ON rt.id = rr.room_type_id
               LEFT JOIN rooms rm      ON rm.id = rr.room_id
               LEFT JOIN rate_plans rp ON rp.id = rr.rate_plan_id
              WHERE rr.reservation_id = ?
              ORDER BY rm.room_number",
            [$id]
        );

        return $reservation;
    }

    /**
     * Arrivals, departures and in-house for one business date — the front desk
     * dashboard, in a single round trip.
     *
     * @return array<string, mixed>
     */
    public static function daySheet(string $businessDate): array
    {
        $arrivals = DB::select(
            "SELECT " . self::selectColumns() . "
               FROM reservations res
               JOIN guests g ON g.id = res.guest_id
              WHERE res.check_in = ?
                AND res.status IN ('TENTATIVE','CONFIRMED')
              ORDER BY res.reservation_code",
            [$businessDate]
        );

        $departures = DB::select(
            "SELECT " . self::selectColumns() . "
               FROM reservations res
               JOIN guests g ON g.id = res.guest_id
              WHERE res.check_out = ?
                AND res.status = 'CHECKED_IN'
              ORDER BY res.reservation_code",
            [$businessDate]
        );

        $inHouse = DB::select(
            "SELECT " . self::selectColumns() . "
               FROM reservations res
               JOIN guests g ON g.id = res.guest_id
              WHERE res.status = 'CHECKED_IN'
                AND ? >= res.check_in AND ? < res.check_out
              ORDER BY res.reservation_code",
            [$businessDate, $businessDate]
        );

        // Arrivals whose date has passed without a check-in. The night audit
        // will mark these no-show, so the desk wants them visible beforehand.
        $overdueArrivals = DB::select(
            "SELECT " . self::selectColumns() . "
               FROM reservations res
               JOIN guests g ON g.id = res.guest_id
              WHERE res.status = 'CONFIRMED' AND res.check_in < ?
              ORDER BY res.check_in",
            [$businessDate]
        );

        // Guests past their departure date who are still in house.
        $overdueDepartures = DB::select(
            "SELECT " . self::selectColumns() . "
               FROM reservations res
               JOIN guests g ON g.id = res.guest_id
              WHERE res.status = 'CHECKED_IN' AND res.check_out < ?
              ORDER BY res.check_out",
            [$businessDate]
        );

        return [
            'business_date'      => $businessDate,
            'arrivals'           => $arrivals,
            'departures'         => $departures,
            'in_house'           => $inHouse,
            'overdue_arrivals'   => $overdueArrivals,
            'overdue_departures' => $overdueDepartures,
            'stats'              => [
                'arrivals'           => count($arrivals),
                'departures'         => count($departures),
                'in_house'           => count($inHouse),
                'overdue_arrivals'   => count($overdueArrivals),
                'overdue_departures' => count($overdueDepartures),
            ],
        ];
    }

    /**
     * Next reservation code, e.g. RES-000123.
     */
    public static function nextCode(): string
    {
        $prefix = SystemConfig::get('reservation_prefix', 'RES') ?? 'RES';

        $row = DB::selectOne(
            'SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(reservation_code, "-", -1) AS UNSIGNED)), 0) AS last
               FROM reservations WHERE reservation_code LIKE ?',
            [$prefix . '-%']
        );

        return sprintf('%s-%06d', $prefix, ((int) ($row['last'] ?? 0)) + 1);
    }
}
