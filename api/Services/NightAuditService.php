<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;
use Throwable;

/**
 * End of day.
 *
 * Closes the current business date: posts the night's room revenue and tax,
 * charges no-shows, opens tomorrow's inventory, and advances the business date.
 * That date is what every other module reads, and this is the only thing that
 * moves it.
 *
 * A full rewrite. The previous version had no namespace, read OUT parameters as
 * object properties (`$errors->has_errors`) when DB returns arrays, and called
 * the procedures with signatures that no longer exist — sp_night_audit_post_room_charges
 * and sp_night_audit_process_no_shows both take the posting user now, so the
 * ledger records who ran the audit instead of assuming user 1.
 *
 * The audit is deliberately NOT wrapped in one big transaction. Each procedure
 * commits its own work, and every posting step is idempotent — guarded on a
 * reference like NA-ROOM-<date>-<room>. A half-finished audit can therefore be
 * re-run safely, which matters far more at 3am than atomicity across the whole
 * run: a transaction spanning every folio in the property would hold locks for
 * the duration and deadlock against the front desk.
 */
final class NightAuditService
{
    /**
     * Pre-flight checks. Reports rather than fixes — the auditor decides.
     *
     * @return array{business_date: string, has_errors: bool, message: string, issues: array<int, string>}
     */
    public function preflight(?string $businessDate = null): array
    {
        $businessDate = $businessDate ?? SystemConfig::businessDate();

        $this->call('sp_night_audit_check_open_txns(?, @has_errors, @error_message)', [$businessDate]);

        $out = DB::selectOne('SELECT @has_errors AS has_errors, @error_message AS error_message');

        $message = (string) ($out['error_message'] ?? '');

        // The procedure returns one run-on string; split it back into the
        // individual findings so the UI can list them.
        $issues = array_values(array_filter(array_map(
            'trim',
            explode('.', $message)
        ), static fn (string $s): bool => $s !== '' && $s !== 'All pre-flight checks passed'));

        return [
            'business_date' => $businessDate,
            'has_errors'    => (bool) ($out['has_errors'] ?? false),
            'message'       => $message,
            'issues'        => $issues,
        ];
    }

    /**
     * Run the audit.
     *
     * @param bool $force Proceed even though pre-flight found problems. Recorded
     *        on the log row, because closing a day over known errors is a
     *        decision someone should have to own.
     * @return array<string, mixed>
     */
    public function run(int $userId, bool $force = false): array
    {
        $businessDate    = SystemConfig::businessDate();
        $newBusinessDate = date('Y-m-d', strtotime($businessDate . ' +1 day'));

        $preflight = $this->preflight($businessDate);

        if ($preflight['has_errors'] && !$force) {
            throw HttpException::conflict(
                'Pre-flight checks failed: ' . $preflight['message']
                . ' Resolve these, or re-run with force to close the day anyway.'
            );
        }

        // Opened before the work so a crash mid-run leaves a RUNNING row behind
        // rather than no evidence that an audit was attempted.
        $logId = DB::insert('night_audit_logs', [
            'run_by'            => $userId,
            'business_date'     => $businessDate,
            'new_business_date' => $newBusinessDate,
            'status'            => 'RUNNING',
        ]);

        $results = [
            'business_date'     => $businessDate,
            'new_business_date' => $newBusinessDate,
            'forced'            => $force,
            'preflight'         => $preflight,
            'steps'             => [],
        ];

        try {
            // 1. Room revenue and tax for every in-house guest.
            $this->call(
                'sp_night_audit_post_room_charges(?, ?, @posted_count, @total_revenue)',
                [$businessDate, $userId]
            );

            $posted = DB::selectOne('SELECT @posted_count AS posted, @total_revenue AS revenue');

            $results['steps'][] = [
                'step'    => 'Post room charges',
                'posted'  => (int) ($posted['posted'] ?? 0),
                'revenue' => round((float) ($posted['revenue'] ?? 0), 2),
            ];

            // 2. Arrivals that never came.
            $this->call('sp_night_audit_process_no_shows(?, ?, @no_show_count)', [$businessDate, $userId]);

            $noShows = DB::selectOne('SELECT @no_show_count AS count');

            $results['steps'][] = [
                'step'  => 'Process no-shows',
                'count' => (int) ($noShows['count'] ?? 0),
            ];

            // 3. Open inventory for the new date.
            $this->call('sp_night_audit_roll_availability(?, @rows)', [$newBusinessDate]);

            $rolled = DB::selectOne('SELECT @rows AS rows_affected');

            $results['steps'][] = [
                'step' => 'Roll availability',
                'rows' => (int) ($rolled['rows_affected'] ?? 0),
            ];

            // 4. Housekeeping for the new day, so the board is ready by morning.
            $generated = (new HousekeepingService())->generateForDate($newBusinessDate, $userId);

            $results['steps'][] = [
                'step'    => 'Generate housekeeping',
                'created' => $generated['created'],
            ];

            // 5. Advance the business date. Last, so that if anything above
            //    failed the day is still open and the audit can be re-run.
            SystemConfig::set('business_date', $newBusinessDate);

            $results['steps'][] = [
                'step' => 'Advance business date',
                'from' => $businessDate,
                'to'   => $newBusinessDate,
            ];

            $results['occupancy'] = $this->occupancySnapshot($businessDate);
            $results['status']    = 'COMPLETED';

            DB::update('night_audit_logs', [
                'status'       => 'COMPLETED',
                'results_json' => json_encode($results),
            ], 'id = :where_id', ['where_id' => $logId]);

            AuditLog::record($userId, 'NIGHT_AUDIT_RUN', null, null, null, [
                'business_date' => $businessDate,
                'new_date'      => $newBusinessDate,
                'forced'        => $force,
            ]);

            return $results;
        } catch (Throwable $e) {
            DB::update('night_audit_logs', [
                'status'        => 'FAILED',
                'error_message' => $e->getMessage(),
                'results_json'  => json_encode($results),
            ], 'id = :where_id', ['where_id' => $logId]);

            throw $e;
        }
    }

    /**
     * Revenue and occupancy for the date just closed.
     *
     * @return array<string, mixed>
     */
    public function occupancySnapshot(string $businessDate): array
    {
        $rooms = DB::selectOne(
            "SELECT
                 (SELECT COUNT(*) FROM rooms
                   WHERE is_active = 1 AND status NOT IN ('OOO','MAINTENANCE')) AS sellable,
                 (SELECT COUNT(DISTINCT rr.room_id)
                    FROM reservation_rooms rr
                    JOIN reservations res ON res.id = rr.reservation_id
                   WHERE res.status = 'CHECKED_IN'
                     AND ? >= res.check_in AND ? < res.check_out) AS occupied",
            [$businessDate, $businessDate]
        ) ?? ['sellable' => 0, 'occupied' => 0];

        $revenue = DB::select(
            'SELECT department_code, SUM(debit) - SUM(credit) AS net
               FROM folio_transactions
              WHERE DATE(tx_date) = ?
              GROUP BY department_code
              ORDER BY net DESC',
            [$businessDate]
        );

        $sellable = (int) $rooms['sellable'];
        $occupied = (int) $rooms['occupied'];
        $total    = 0.0;

        foreach ($revenue as $line) {
            if ($line['department_code'] !== 'PAYMENT') {
                $total += (float) $line['net'];
            }
        }

        return [
            'sellable_rooms' => $sellable,
            'occupied_rooms' => $occupied,
            'occupancy_pct'  => $sellable > 0 ? round(($occupied / $sellable) * 100, 1) : 0.0,
            // Average daily rate over rooms actually sold, which is the figure
            // a manager compares between nights.
            'adr'            => $occupied > 0
                ? round($this->departmentTotal($revenue, 'ROOM') / $occupied, 2)
                : 0.0,
            'revenue'        => $revenue,
            'total_revenue'  => round($total, 2),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $revenue
     */
    private function departmentTotal(array $revenue, string $department): float
    {
        foreach ($revenue as $line) {
            if ($line['department_code'] === $department) {
                return (float) $line['net'];
            }
        }

        return 0.0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function history(int $limit = 30): array
    {
        return DB::select(
            'SELECT n.*, u.full_name AS run_by_name
               FROM night_audit_logs n
               LEFT JOIN users u ON u.id = n.run_by
              ORDER BY n.id DESC
              LIMIT ' . max(1, min($limit, 200))
        );
    }

    /**
     * Call a stored procedure.
     *
     * The cursor has to be closed before the next statement: MySQL returns an
     * extra empty result set for a CALL, and leaving it open makes the
     * following SELECT of the OUT parameters fail with "Cannot execute queries
     * while other unbuffered queries are active".
     *
     * @param array<int, mixed> $bindings
     */
    private function call(string $procedureCall, array $bindings): void
    {
        $statement = DB::connection()->prepare('CALL ' . $procedureCall);
        $statement->execute($bindings);
        $statement->closeCursor();
    }
}
