<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Models\SystemConfig;

/**
 * Cross-module reporting: the dashboard and the property's books.
 *
 * Everything monetary is derived from folio_transactions, which is the one
 * append-only ledger every module posts into — room charges from the night
 * audit, F&B from the POS and the restaurant, minibar from housekeeping,
 * laundry, events. That is what makes a single set of books possible rather
 * than each module reporting its own numbers.
 *
 * Dates are compared against the property's business date, not the wall clock.
 */
final class ReportingService
{
    /**
     * Everything the dashboard needs, in one round trip.
     *
     * Assembled server-side deliberately: a dozen parallel requests from the
     * browser would each see a slightly different moment, and an occupancy
     * figure that disagrees with the room list underneath it destroys trust in
     * the whole screen.
     *
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $businessDate = SystemConfig::businessDate();

        return [
            'business_date' => $businessDate,
            'currency'      => SystemConfig::currency(),
            'rooms'         => $this->roomMix(),
            'today'         => $this->todayCounts($businessDate),
            'revenue'       => $this->revenueByDepartment($businessDate, $businessDate),
            'trend'         => $this->revenueTrend($businessDate, 14),
            'occupancy'     => $this->occupancyTrend($businessDate, 14),
            'housekeeping'  => $this->housekeepingProgress($businessDate),
            'kitchen'       => $this->kitchenLoad(),
            'fb'            => $this->fbToday($businessDate),
            'stock'         => $this->stockAlerts(),
            'ledger'        => $this->outstanding(),
            'settlement'    => $this->settlementMix($businessDate, $businessDate),
        ];
    }

    /**
     * Room status mix, for the doughnut.
     *
     * @return array<string, mixed>
     */
    public function roomMix(): array
    {
        $rows = DB::select(
            'SELECT status, COUNT(*) AS total FROM rooms WHERE is_active = 1 GROUP BY status'
        );

        $mix = array_fill_keys(
            ['VACANT_CLEAN', 'VACANT_DIRTY', 'INSPECTED', 'OCCUPIED', 'OOO', 'MAINTENANCE'],
            0
        );

        foreach ($rows as $row) {
            $mix[(string) $row['status']] = (int) $row['total'];
        }

        $total = array_sum($mix);
        // Occupancy is measured against sellable inventory, so rooms out of
        // service do not flatter the figure.
        $sellable = $total - $mix['OOO'] - $mix['MAINTENANCE'];

        return [
            'mix'            => $mix,
            'total'          => $total,
            'sellable'       => $sellable,
            'occupancy_pct'  => $sellable > 0 ? round(($mix['OCCUPIED'] / $sellable) * 100, 1) : 0.0,
        ];
    }

    /**
     * @return array<string, int>
     */
    public function todayCounts(string $businessDate): array
    {
        $row = DB::selectOne(
            "SELECT
                 (SELECT COUNT(*) FROM reservations
                   WHERE check_in = ? AND status IN ('CONFIRMED','TENTATIVE'))   AS arrivals,
                 (SELECT COUNT(*) FROM reservations
                   WHERE check_out = ? AND status = 'CHECKED_IN')                AS departures,
                 (SELECT COUNT(*) FROM reservations
                   WHERE status = 'CHECKED_IN' AND ? >= check_in AND ? < check_out) AS in_house,
                 (SELECT COUNT(*) FROM reservations
                   WHERE status = 'CONFIRMED' AND check_in < ?)                  AS overdue_arrivals,
                 (SELECT COUNT(*) FROM reservations
                   WHERE status = 'CHECKED_IN' AND check_out < ?)                AS overdue_departures,
                 (SELECT COUNT(*) FROM reservations
                   WHERE DATE(created_at) = ?)                                   AS booked_today",
            [$businessDate, $businessDate, $businessDate, $businessDate,
             $businessDate, $businessDate, $businessDate]
        ) ?? [];

        return array_map('intval', $row);
    }

    /**
     * Net movement per department over a range.
     *
     * PAYMENT is returned alongside but flagged, because it is settlement
     * against charges rather than revenue — adding it to the others would net
     * the day's takings to roughly zero.
     *
     * @return array<int, array<string, mixed>>
     */
    public function revenueByDepartment(string $from, string $to): array
    {
        $rows = DB::select(
            'SELECT department_code,
                    SUM(debit)  AS charges,
                    SUM(credit) AS credits,
                    SUM(debit) - SUM(credit) AS net,
                    COUNT(*) AS entries
               FROM folio_transactions
              WHERE DATE(tx_date) BETWEEN ? AND ?
              GROUP BY department_code
              ORDER BY net DESC',
            [$from, $to]
        );

        foreach ($rows as &$row) {
            $row['is_settlement'] = $row['department_code'] === 'PAYMENT';
            $row['net'] = round((float) $row['net'], 2);
            $row['charges'] = round((float) $row['charges'], 2);
            $row['credits'] = round((float) $row['credits'], 2);
        }
        unset($row);

        return $rows;
    }

    /**
     * Revenue per day for the line chart. Excludes settlements.
     *
     * @return array<int, array<string, mixed>>
     */
    public function revenueTrend(string $businessDate, int $days): array
    {
        return DB::select(
            "SELECT DATE(tx_date) AS day,
                    ROUND(SUM(CASE WHEN department_code = 'ROOM' THEN debit - credit ELSE 0 END), 2) AS rooms,
                    ROUND(SUM(CASE WHEN department_code = 'F&B'  THEN debit - credit ELSE 0 END), 2) AS fb,
                    ROUND(SUM(CASE WHEN department_code NOT IN ('ROOM','F&B','PAYMENT')
                                   THEN debit - credit ELSE 0 END), 2)                              AS other,
                    ROUND(SUM(CASE WHEN department_code <> 'PAYMENT'
                                   THEN debit - credit ELSE 0 END), 2)                              AS total
               FROM folio_transactions
              WHERE DATE(tx_date) > DATE_SUB(?, INTERVAL ? DAY)
                AND DATE(tx_date) <= ?
              GROUP BY DATE(tx_date)
              ORDER BY day",
            [$businessDate, $days, $businessDate]
        );
    }

    /**
     * Rooms sold per night, from the reservations rather than the ledger, so
     * nights not yet posted still appear.
     *
     * @return array<int, array<string, mixed>>
     */
    public function occupancyTrend(string $businessDate, int $days): array
    {
        return DB::select(
            "WITH RECURSIVE d (day) AS (
                 SELECT DATE_SUB(?, INTERVAL ? DAY)
                 UNION ALL
                 SELECT day + INTERVAL 1 DAY FROM d WHERE day < ?
             )
             SELECT d.day,
                    (SELECT COUNT(DISTINCT rr.room_id)
                       FROM reservation_rooms rr
                       JOIN reservations res ON res.id = rr.reservation_id
                      WHERE res.status IN ('CHECKED_IN','CHECKED_OUT')
                        AND d.day >= res.check_in AND d.day < res.check_out) AS rooms_sold,
                    (SELECT COUNT(*) FROM rooms r
                      WHERE r.is_active = 1 AND r.status NOT IN ('OOO','MAINTENANCE')) AS sellable
               FROM d
              ORDER BY d.day",
            [$businessDate, $days, $businessDate]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function housekeepingProgress(string $businessDate): array
    {
        $row = DB::selectOne(
            "SELECT
                 SUM(status = 'PENDING')     AS pending,
                 SUM(status = 'IN_PROGRESS') AS in_progress,
                 SUM(status = 'COMPLETED')   AS completed,
                 SUM(status = 'VERIFIED')    AS verified,
                 COUNT(*)                    AS total
               FROM housekeeping_tasks WHERE task_date = ?",
            [$businessDate]
        ) ?? [];

        $counts = array_map('intval', $row);
        $counts['done_pct'] = ($counts['total'] ?? 0) > 0
            ? round((($counts['completed'] + $counts['verified']) / $counts['total']) * 100, 1)
            : 0.0;

        return $counts;
    }

    /**
     * Live kitchen load, and whether anything is past its station's threshold.
     *
     * @return array<string, mixed>
     */
    public function kitchenLoad(): array
    {
        $stations = DB::select(
            "SELECT s.name, s.code,
                    SUM(t.status = 'NEW')       AS new_tickets,
                    SUM(t.status = 'PREPARING') AS preparing,
                    SUM(t.status = 'READY')     AS ready,
                    SUM(t.priority = 'ALLERGY') AS allergy,
                    SUM(TIMESTAMPDIFF(MINUTE, t.created_at, NOW()) >= s.critical_minutes
                        AND t.status IN ('NEW','PREPARING')) AS overdue
               FROM kds_stations s
               LEFT JOIN kds_tickets t ON t.station_id = s.id
                    AND t.status IN ('NEW','PREPARING','READY')
              WHERE s.is_active = 1 AND s.station_type = 'PREP'
              GROUP BY s.id, s.name, s.code
              ORDER BY s.display_order"
        );

        $active = 0;
        $overdue = 0;

        foreach ($stations as $station) {
            $active  += (int) $station['new_tickets'] + (int) $station['preparing'] + (int) $station['ready'];
            $overdue += (int) $station['overdue'];
        }

        return ['stations' => $stations, 'active' => $active, 'overdue' => $overdue];
    }

    /**
     * @return array<string, mixed>
     */
    public function fbToday(string $businessDate): array
    {
        $row = DB::selectOne(
            "SELECT COUNT(*) AS orders,
                    ROUND(COALESCE(SUM(total), 0), 2) AS total,
                    ROUND(COALESCE(AVG(total), 0), 2) AS average_check,
                    COALESCE(SUM(covers), 0) AS covers
               FROM fb_orders
              WHERE DATE(created_at) = ? AND status <> 'CANCELLED'",
            [$businessDate]
        ) ?? [];

        $byOutlet = DB::select(
            "SELECT o.name AS outlet, COUNT(*) AS orders,
                    ROUND(COALESCE(SUM(f.total), 0), 2) AS total
               FROM fb_orders f
               JOIN fb_outlets o ON o.id = f.outlet_id
              WHERE DATE(f.created_at) = ? AND f.status <> 'CANCELLED'
              GROUP BY o.id, o.name
              ORDER BY total DESC",
            [$businessDate]
        );

        return [
            'orders'        => (int) ($row['orders'] ?? 0),
            'total'         => round((float) ($row['total'] ?? 0), 2),
            'average_check' => round((float) ($row['average_check'] ?? 0), 2),
            'covers'        => (int) ($row['covers'] ?? 0),
            'by_outlet'     => $byOutlet,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function stockAlerts(): array
    {
        $row = DB::selectOne(
            'SELECT
                 SUM(COALESCE(sl.qty_on_hand,0) <= 0) AS out_of_stock,
                 SUM(COALESCE(sl.qty_on_hand,0) > 0
                     AND COALESCE(sl.qty_on_hand,0) <= i.reorder_level) AS low_stock,
                 ROUND(SUM(COALESCE(sl.qty_on_hand,0) * i.avg_cost), 2) AS value
               FROM stock_levels sl
               JOIN inventory_items i ON i.id = sl.item_id
              WHERE i.is_active = 1'
        ) ?? [];

        return [
            'out_of_stock' => (int) ($row['out_of_stock'] ?? 0),
            'low_stock'    => (int) ($row['low_stock'] ?? 0),
            'value'        => round((float) ($row['value'] ?? 0), 2),
            'items'        => DB::select(
                'SELECT i.name, i.sku, i.reorder_level, l.name AS location,
                        COALESCE(sl.qty_on_hand, 0) AS on_hand
                   FROM stock_levels sl
                   JOIN inventory_items i     ON i.id = sl.item_id
                   JOIN inventory_locations l ON l.id = sl.location_id
                  WHERE i.is_active = 1
                    AND COALESCE(sl.qty_on_hand, 0) <= i.reorder_level
                  ORDER BY (COALESCE(sl.qty_on_hand,0) / NULLIF(i.reorder_level,0))
                  LIMIT 12'
            ),
        ];
    }

    /**
     * Money owed to the property, split by whether the guest is still here.
     *
     * A departed guest with a balance is a collection problem; an in-house one
     * is just a bill in progress, so lumping them together hides the first.
     *
     * @return array<string, mixed>
     */
    public function outstanding(): array
    {
        $row = DB::selectOne(
            "SELECT
                 ROUND(COALESCE(SUM(CASE WHEN res.status = 'CHECKED_IN'
                                         THEN f.balance ELSE 0 END), 0), 2) AS in_house,
                 ROUND(COALESCE(SUM(CASE WHEN res.status <> 'CHECKED_IN' OR res.id IS NULL
                                         THEN f.balance ELSE 0 END), 0), 2) AS departed,
                 COUNT(*) AS open_folios
               FROM folios f
               LEFT JOIN reservations res ON res.id = f.reservation_id
              WHERE f.status = 'OPEN' AND f.balance <> 0"
        ) ?? [];

        return [
            'in_house'    => round((float) ($row['in_house'] ?? 0), 2),
            'departed'    => round((float) ($row['departed'] ?? 0), 2),
            'open_folios' => (int) ($row['open_folios'] ?? 0),
        ];
    }

    /**
     * How guests actually paid, for the settlement doughnut.
     *
     * @return array<int, array<string, mixed>>
     */
    public function settlementMix(string $from, string $to): array
    {
        return DB::select(
            "SELECT COALESCE(payment_method, 'UNSPECIFIED') AS method,
                    ROUND(SUM(credit), 2) AS total,
                    COUNT(*) AS entries
               FROM folio_transactions
              WHERE department_code = 'PAYMENT'
                AND DATE(tx_date) BETWEEN ? AND ?
              GROUP BY payment_method
              ORDER BY total DESC",
            [$from, $to]
        );
    }

    // -- Accounting ----------------------------------------------------------

    /**
     * The property's books for a range.
     *
     * @return array<string, mixed>
     */
    public function accounting(string $from, string $to): array
    {
        $departments = $this->revenueByDepartment($from, $to);

        $revenue = 0.0;

        foreach ($departments as $line) {
            if (!$line['is_settlement']) {
                $revenue += (float) $line['net'];
            }
        }

        $settled = 0.0;

        foreach ($this->settlementMix($from, $to) as $line) {
            $settled += (float) $line['total'];
        }

        return [
            'from'        => $from,
            'to'          => $to,
            'currency'    => SystemConfig::currency(),
            'tax_label'   => SystemConfig::get('tax_label', 'VAT'),
            'departments' => $departments,
            'settlement'  => $this->settlementMix($from, $to),
            'totals'      => [
                'revenue'     => round($revenue, 2),
                'settled'     => round($settled, 2),
                // What was charged in the period but not yet paid within it.
                'movement'    => round($revenue - $settled, 2),
            ],
            'tax'         => $this->taxCollected($from, $to),
            'guest_ledger' => $this->guestLedger(),
            'daily'       => $this->dailySummary($from, $to),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function taxCollected(string $from, string $to): array
    {
        $row = DB::selectOne(
            "SELECT ROUND(SUM(debit - credit), 2) AS total, COUNT(*) AS entries
               FROM folio_transactions
              WHERE department_code = 'TAX' AND DATE(tx_date) BETWEEN ? AND ?",
            [$from, $to]
        ) ?? [];

        return [
            'total'   => round((float) ($row['total'] ?? 0), 2),
            'entries' => (int) ($row['entries'] ?? 0),
        ];
    }

    /**
     * Open folios with a balance — the receivables list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function guestLedger(): array
    {
        return DB::select(
            "SELECT f.id AS folio_id, f.folio_number, f.balance, f.status,
                    res.reservation_code, res.status AS reservation_status,
                    res.check_out,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name,
                    (SELECT GROUP_CONCAT(r.room_number)
                       FROM reservation_rooms rr JOIN rooms r ON r.id = rr.room_id
                      WHERE rr.reservation_id = res.id) AS rooms,
                    DATEDIFF(CURDATE(), res.check_out) AS days_since_departure
               FROM folios f
               LEFT JOIN reservations res ON res.id = f.reservation_id
               LEFT JOIN guests g         ON g.id = f.guest_id
              WHERE f.status = 'OPEN' AND f.balance <> 0
              ORDER BY (res.status <> 'CHECKED_IN') DESC, f.balance DESC"
        );
    }

    /**
     * Day-by-day revenue and settlement, for the accounting grid.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dailySummary(string $from, string $to): array
    {
        return DB::select(
            "SELECT DATE(tx_date) AS day,
                    ROUND(SUM(CASE WHEN department_code = 'ROOM' THEN debit - credit ELSE 0 END), 2) AS rooms,
                    ROUND(SUM(CASE WHEN department_code = 'F&B'  THEN debit - credit ELSE 0 END), 2) AS fb,
                    ROUND(SUM(CASE WHEN department_code = 'TAX'  THEN debit - credit ELSE 0 END), 2) AS tax,
                    ROUND(SUM(CASE WHEN department_code NOT IN ('ROOM','F&B','TAX','PAYMENT')
                                   THEN debit - credit ELSE 0 END), 2) AS other,
                    ROUND(SUM(CASE WHEN department_code <> 'PAYMENT'
                                   THEN debit - credit ELSE 0 END), 2) AS revenue,
                    ROUND(SUM(CASE WHEN department_code = 'PAYMENT' THEN credit ELSE 0 END), 2) AS settled
               FROM folio_transactions
              WHERE DATE(tx_date) BETWEEN ? AND ?
              GROUP BY DATE(tx_date)
              ORDER BY day DESC",
            [$from, $to]
        );
    }
}
