<?php

declare(strict_types=1);

namespace Stayio\Services\Rooms;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\SystemConfig;

/**
 * Availability and rate quotation.
 *
 * Replaces docs/_drafts/checkAvailability.draft.php, which could not run — it
 * was a bare `public function` at file scope, so the file was a PHP parse
 * error. Its query also had three defects worth recording, because they are
 * easy to reintroduce:
 *
 *   1. It joined rate_plans on room_type_id alone. A room type with three rate
 *      plans produced three rows per night, so `count($results) === $nights`
 *      never held and everything was reported unavailable.
 *   2. `max(array_column($results, 'min_stay'))` over a column that is usually
 *      NULL returns NULL, not the strictest restriction.
 *   3. It summed a nightly rate that was already multiplied out, then
 *      multiplied by rooms again.
 *
 * Availability is counted from availability_controls, not from the rooms table,
 * so a property can deliberately oversell (105 sellable against 100 built) and
 * so a stop-sell is honoured.
 */
final class AvailabilityService
{
    /**
     * Nightly availability for one room type across a date range.
     *
     * @return array{
     *   available: bool, nights: int, room_type_id: int,
     *   nightly: array<int, array<string, mixed>>, total: float,
     *   restrictions: array<string, mixed>, blocked: array<int, string>
     * }
     */
    public function check(
        int $roomTypeId,
        string $checkIn,
        string $checkOut,
        int $roomsNeeded = 1,
    ): array {
        $nights = $this->nights($checkIn, $checkOut);

        $rows = DB::select(
            'SELECT ac.control_date,
                    ac.total_rooms,
                    ac.sold_rooms,
                    GREATEST(ac.total_rooms - ac.sold_rooms, 0) AS available,
                    ac.stop_sell,
                    ac.rate_override,
                    ac.min_stay_override,
                    ac.max_stay_override,
                    rt.base_rate
               FROM availability_controls ac
               JOIN room_types rt ON rt.id = ac.room_type_id
              WHERE ac.room_type_id = ?
                AND ac.control_date >= ?
                AND ac.control_date <  ?
              ORDER BY ac.control_date',
            [$roomTypeId, $checkIn, $checkOut]
        );

        $blocked  = [];
        $nightly  = [];
        $total    = 0.0;
        $minStay  = 1;
        $maxStay  = 365;

        foreach ($rows as $row) {
            $date  = (string) $row['control_date'];
            $rate  = (float) ($row['rate_override'] ?? $row['base_rate']);
            $free  = (int) $row['available'];
            $stop  = (bool) $row['stop_sell'];

            if ($stop) {
                $blocked[] = $date . ' (stop sell)';
            } elseif ($free < $roomsNeeded) {
                $blocked[] = $date . ' (' . $free . ' left)';
            }

            // Restrictions tighten across the stay: the strictest minimum and
            // the most permissive maximum that every night allows.
            if ($row['min_stay_override'] !== null) {
                $minStay = max($minStay, (int) $row['min_stay_override']);
            }

            if ($row['max_stay_override'] !== null) {
                $maxStay = min($maxStay, (int) $row['max_stay_override']);
            }

            $nightly[] = [
                'date'      => $date,
                'available' => $free,
                'stop_sell' => $stop,
                'rate'      => round($rate, 2),
            ];

            $total += $rate * $roomsNeeded;
        }

        // A night with no availability_controls row is not sellable: inventory
        // has not been opened for it. Silently treating it as free is how a
        // property ends up overbooked beyond its own limit.
        if (count($rows) < $nights) {
            $blocked[] = sprintf(
                '%d night(s) in this range have no inventory open',
                $nights - count($rows)
            );
        }

        $reasons = $blocked;

        if ($nights < $minStay) {
            $reasons[] = sprintf('Minimum stay is %d night(s)', $minStay);
        }

        if ($nights > $maxStay) {
            $reasons[] = sprintf('Maximum stay is %d night(s)', $maxStay);
        }

        return [
            'room_type_id' => $roomTypeId,
            'available'    => $reasons === [],
            'nights'       => $nights,
            'nightly'      => $nightly,
            'total'        => round($total, 2),
            'restrictions' => ['min_stay' => $minStay, 'max_stay' => $maxStay],
            'blocked'      => $reasons,
        ];
    }

    /**
     * Availability for every active room type — the booking screen's grid.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchAll(string $checkIn, string $checkOut, int $roomsNeeded = 1, ?int $guests = null): array
    {
        $types = DB::select(
            'SELECT id, code, name, base_rate, base_capacity, max_capacity
               FROM room_types
              WHERE is_active = 1'
            . ($guests !== null ? ' AND max_capacity >= ?' : '')
            . ' ORDER BY base_rate',
            $guests !== null ? [$guests] : []
        );

        $results = [];

        foreach ($types as $type) {
            $check = $this->check((int) $type['id'], $checkIn, $checkOut, $roomsNeeded);

            $results[] = $type + [
                'available'      => $check['available'],
                'nights'         => $check['nights'],
                'total'          => $check['total'],
                'average_nightly' => $check['nights'] > 0
                    ? round($check['total'] / $check['nights'] / max(1, $roomsNeeded), 2)
                    : 0.0,
                'blocked'        => $check['blocked'],
                'nightly'        => $check['nightly'],
                'rate_plans'     => $this->ratePlansFor((int) $type['id'], $checkIn),
            ];
        }

        return $results;
    }

    /**
     * Rate plans sellable for a room type on a given date, with derived rates
     * already resolved.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ratePlansFor(int $roomTypeId, string $date): array
    {
        $plans = DB::select(
            'SELECT * FROM rate_plans
              WHERE room_type_id = ? AND is_active = 1
                AND (valid_from IS NULL OR valid_from <= ?)
                AND (valid_to   IS NULL OR valid_to   >= ?)
              ORDER BY code',
            [$roomTypeId, $date, $date]
        );

        $resolved = [];

        foreach ($plans as $plan) {
            // A plan restricted to certain days of week is only offered when
            // the arrival date is one of them.
            if (!empty($plan['day_of_week'])) {
                $days = array_map('trim', explode(',', (string) $plan['day_of_week']));

                if (!in_array(date('D', strtotime($date)), $days, true)) {
                    continue;
                }
            }

            $plan['effective_rate'] = $this->resolveRate((int) $plan['id']);
            $resolved[] = $plan;
        }

        return $resolved;
    }

    /**
     * Resolve a rate plan's actual nightly rate, following its derivation.
     *
     *   FIXED    use base_rate as declared
     *   PERCENT  parent rate adjusted by derivation_value percent
     *   LINKED   parent rate plus derivation_value
     *
     * The schema models all three but nothing implemented them, so every
     * derived plan would have quoted its base_rate of 0.00 — the corporate and
     * NGO plans in the seed are all derived, so they would all have been free.
     *
     * @param array<int, int> $seen Guards against a cycle in parent links.
     */
    public function resolveRate(int $ratePlanId, array $seen = []): float
    {
        if (in_array($ratePlanId, $seen, true)) {
            throw new HttpException(
                'Rate plan ' . $ratePlanId . ' derives from itself.',
                500
            );
        }

        $seen[] = $ratePlanId;

        $plan = DB::selectOne('SELECT * FROM rate_plans WHERE id = ?', [$ratePlanId]);

        if ($plan === null) {
            throw HttpException::notFound('Rate plan ' . $ratePlanId);
        }

        $type = (string) $plan['derivation_type'];

        if ($type === 'FIXED' || $plan['parent_rate_plan_id'] === null) {
            return round((float) $plan['base_rate'], 2);
        }

        $parent = $this->resolveRate((int) $plan['parent_rate_plan_id'], $seen);
        $value  = (float) ($plan['derivation_value'] ?? 0);

        return round(match ($type) {
            'PERCENT' => $parent * (1 + ($value / 100)),
            'LINKED'  => $parent + $value,
            default   => (float) $plan['base_rate'],
        }, 2);
    }

    /**
     * Rooms of a type that are free for the whole stay.
     *
     * Excludes rooms out of service, and rooms already committed to an
     * overlapping reservation. The overlap test is `check_in < to AND
     * check_out > from`: a departure and an arrival on the same date do not
     * clash, because the departing guest leaves in the morning.
     *
     * @return array<int, array<string, mixed>>
     */
    public function assignableRooms(int $roomTypeId, string $checkIn, string $checkOut): array
    {
        return DB::select(
            "SELECT r.id, r.room_number, r.status, r.housekeeping_status, r.wing,
                    f.floor_number, f.name AS floor_name
               FROM rooms r
               LEFT JOIN floors f ON f.id = r.floor_id
              WHERE r.room_type_id = ?
                AND r.is_active = 1
                AND r.status NOT IN ('OOO','MAINTENANCE')
                AND NOT EXISTS (
                    SELECT 1
                      FROM reservation_rooms rr
                      JOIN reservations res ON res.id = rr.reservation_id
                     WHERE rr.room_id = r.id
                       AND res.status IN ('TENTATIVE','CONFIRMED','CHECKED_IN')
                       AND res.check_in  < ?
                       AND res.check_out > ?
                )
              ORDER BY r.room_number",
            [$roomTypeId, $checkOut, $checkIn]
        );
    }

    /**
     * Move the sold count for every night of a stay.
     *
     * @param int $delta +1 when a booking takes inventory, -1 when it releases.
     */
    public function adjustSold(int $roomTypeId, string $checkIn, string $checkOut, int $delta): void
    {
        DB::statement(
            'UPDATE availability_controls
                SET sold_rooms = GREATEST(sold_rooms + ?, 0)
              WHERE room_type_id = ?
                AND control_date >= ?
                AND control_date <  ?',
            [$delta, $roomTypeId, $checkIn, $checkOut]
        );
    }

    /**
     * Nights between two dates, validating the range.
     */
    public function nights(string $checkIn, string $checkOut): int
    {
        $in  = strtotime($checkIn);
        $out = strtotime($checkOut);

        if ($in === false || $out === false) {
            throw new HttpException('Arrival and departure must be valid dates.', 422);
        }

        if ($out <= $in) {
            throw new HttpException('Departure must be after arrival.', 422);
        }

        return (int) round(($out - $in) / 86400);
    }

    /**
     * Open inventory for any date in the range that has none, so a booking made
     * beyond the seeded horizon does not fail.
     */
    public function ensureInventory(string $checkIn, string $checkOut): void
    {
        DB::statement(
            "INSERT INTO availability_controls (room_type_id, control_date, total_rooms, sold_rooms)
             SELECT rt.id, d.control_date,
                    (SELECT COUNT(*) FROM rooms r
                      WHERE r.room_type_id = rt.id AND r.is_active = 1
                        AND r.status NOT IN ('OOO','MAINTENANCE')),
                    0
               FROM room_types rt
               CROSS JOIN (
                   WITH RECURSIVE dates (control_date) AS (
                       SELECT ?
                       UNION ALL
                       SELECT control_date + INTERVAL 1 DAY FROM dates
                        WHERE control_date < DATE_SUB(?, INTERVAL 1 DAY)
                   )
                   SELECT control_date FROM dates
               ) d
              WHERE rt.is_active = 1
             ON DUPLICATE KEY UPDATE availability_controls.control_date = availability_controls.control_date",
            [$checkIn, $checkOut]
        );
    }

    public function businessDate(): string
    {
        return SystemConfig::businessDate();
    }
}
