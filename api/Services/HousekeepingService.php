<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\HousekeepingTask;
use Stayio\Models\SystemConfig;

/**
 * Housekeeping: the day's task list, its lifecycle, and minibar posting.
 *
 * The status flow is deliberately four-step rather than three:
 *
 *   PENDING -> IN_PROGRESS -> COMPLETED -> VERIFIED
 *
 * COMPLETED is the attendant saying they are finished; VERIFIED is a supervisor
 * confirming it. Only VERIFIED returns the room to sale as INSPECTED. Letting
 * an attendant mark their own work sellable is how a guest is walked into a
 * room that was never checked.
 */
final class HousekeepingService
{
    public function __construct(
        private readonly RoomStatusService $rooms = new RoomStatusService(),
        private readonly FolioService $folios = new FolioService(),
    ) {
    }

    /**
     * Build the day's task list from the state of the rooms.
     *
     * Idempotent: a room that already has an open task for the date is skipped,
     * so this can be run repeatedly — after the night audit, and again when the
     * supervisor opens the board.
     *
     * @return array{created: int, skipped: int, tasks: array<int, array<string, mixed>>}
     */
    public function generateForDate(?string $date, int $userId): array
    {
        $date = $date ?? SystemConfig::businessDate();

        return DB::transaction(function () use ($date, $userId): array {
            // Every room needing attention, with the reason. A departure is a
            // full strip; an occupied room is a stayover service; a vacant
            // dirty room is a turnaround left from yesterday.
            $candidates = DB::select(
                "SELECT r.id AS room_id, r.room_number, r.housekeeping_status,
                        CASE
                            WHEN EXISTS (
                                SELECT 1 FROM reservation_rooms rr
                                JOIN reservations res ON res.id = rr.reservation_id
                                WHERE rr.room_id = r.id AND res.status = 'CHECKED_IN'
                                  AND res.check_out = ?
                            ) THEN 'CLEANING'
                            WHEN r.status = 'OCCUPIED' THEN 'TURNDOWN'
                            ELSE 'CLEANING'
                        END AS task_type,
                        CASE
                            -- A room someone arrives into today is the priority:
                            -- it has a deadline the others do not.
                            WHEN EXISTS (
                                SELECT 1 FROM reservation_rooms rr
                                JOIN reservations res ON res.id = rr.reservation_id
                                WHERE rr.room_id = r.id
                                  AND res.status IN ('CONFIRMED','TENTATIVE')
                                  AND res.check_in = ?
                            ) THEN 'HIGH'
                            ELSE 'NORMAL'
                        END AS priority
                   FROM rooms r
                  WHERE r.is_active = 1
                    AND r.status NOT IN ('OOO','MAINTENANCE')
                    AND (r.housekeeping_status IN ('DIRTY','CLEANING') OR r.status = 'OCCUPIED')
                    AND NOT EXISTS (
                        SELECT 1 FROM housekeeping_tasks h
                         WHERE h.room_id = r.id
                           AND h.task_date = ?
                           AND h.status IN ('PENDING','IN_PROGRESS','COMPLETED')
                    )
                  ORDER BY r.room_number",
                [$date, $date, $date]
            );

            $created = 0;

            foreach ($candidates as $room) {
                HousekeepingTask::create([
                    'room_id'           => (int) $room['room_id'],
                    'task_type'         => $room['task_type'],
                    'priority'          => $room['priority'],
                    'status'            => 'PENDING',
                    'task_date'         => $date,
                    'estimated_minutes' => $room['task_type'] === 'TURNDOWN' ? 15 : 30,
                ]);

                $created++;
            }

            AuditLog::record($userId, 'HOUSEKEEPING_GENERATED', null, null, null, [
                'date'    => $date,
                'created' => $created,
            ]);

            return [
                'created' => $created,
                'skipped' => 0,
                'tasks'   => HousekeepingTask::board(['date' => $date]),
            ];
        });
    }

    /**
     * Assign a task to an attendant.
     */
    public function assign(int $taskId, ?int $attendantId, int $userId): array
    {
        $task = HousekeepingTask::findOrFail($taskId);

        if (in_array($task['status'], ['COMPLETED', 'VERIFIED'], true)) {
            throw HttpException::conflict('That task is already finished.');
        }

        HousekeepingTask::updateById($taskId, ['assigned_to' => $attendantId]);

        AuditLog::record($userId, 'HOUSEKEEPING_ASSIGNED', 'housekeeping_task', $taskId, null, [
            'assigned_to' => $attendantId,
        ]);

        return $this->one($taskId);
    }

    /**
     * Attendant starts work. The room goes to CLEANING so the front desk can
     * see it is being serviced rather than merely dirty.
     */
    public function start(int $taskId, int $userId, string $actorName): array
    {
        return DB::transaction(function () use ($taskId, $userId, $actorName): array {
            $task = HousekeepingTask::findOrFail($taskId);

            if ($task['status'] !== 'PENDING') {
                throw HttpException::conflict(
                    'That task is already ' . strtolower(str_replace('_', ' ', (string) $task['status'])) . '.'
                );
            }

            HousekeepingTask::updateById($taskId, [
                'status'     => 'IN_PROGRESS',
                'started_at' => date('Y-m-d H:i:s'),
                // An unassigned task picked up from the board belongs to
                // whoever started it.
                'assigned_to' => $task['assigned_to'] ?? $userId,
            ]);

            $this->rooms->setHousekeepingStatus((int) $task['room_id'], 'CLEANING', $userId, $actorName);

            return $this->one($taskId);
        });
    }

    /**
     * Attendant finishes.
     *
     * The room does NOT become sellable here — it waits for inspection. What
     * changes is that it is no longer being worked on.
     *
     * @param array<int, string>|null $photos
     */
    public function complete(int $taskId, int $userId, string $actorName, ?string $notes, ?array $photos): array
    {
        return DB::transaction(function () use ($taskId, $userId, $actorName, $notes, $photos): array {
            $task = HousekeepingTask::findOrFail($taskId);

            if ($task['status'] !== 'IN_PROGRESS') {
                throw HttpException::conflict('Start the task before completing it.');
            }

            $minutes = $task['started_at'] !== null
                ? max(1, (int) round((time() - strtotime((string) $task['started_at'])) / 60))
                : null;

            HousekeepingTask::updateById($taskId, [
                'status'         => 'COMPLETED',
                'completed_at'   => date('Y-m-d H:i:s'),
                'actual_minutes' => $minutes,
                'notes'          => $notes,
                'photos'         => $photos === null ? null : json_encode(array_values($photos)),
            ]);

            // CLEAN, not INSPECTED: the supervisor decides whether it may be
            // sold. A turndown on an occupied room leaves it occupied.
            $this->rooms->setHousekeepingStatus((int) $task['room_id'], 'CLEAN', $userId, $actorName);

            AuditLog::record($userId, 'HOUSEKEEPING_COMPLETED', 'housekeeping_task', $taskId, null, [
                'minutes' => $minutes,
            ]);

            return $this->one($taskId);
        });
    }

    /**
     * Supervisor inspects. A passing score returns the room to sale.
     *
     * @param int $score 1..5.
     */
    public function verify(int $taskId, int $score, ?string $notes, int $userId, string $actorName): array
    {
        if ($score < 1 || $score > 5) {
            throw new HttpException('An inspection score must be between 1 and 5.', 422);
        }

        return DB::transaction(function () use ($taskId, $score, $notes, $userId, $actorName): array {
            $task = HousekeepingTask::findOrFail($taskId);

            if ($task['status'] !== 'COMPLETED') {
                throw HttpException::conflict('Only a completed task can be inspected.');
            }

            // A failing inspection sends the room back to the attendant rather
            // than passing it: reopening the task is the whole point of the
            // check.
            $passed = $score >= 3;

            HousekeepingTask::updateById($taskId, [
                'status'           => $passed ? 'VERIFIED' : 'IN_PROGRESS',
                'inspection_score' => $score,
                'verified_by'      => $userId,
                'verified_at'      => date('Y-m-d H:i:s'),
                'notes'            => $notes ?? $task['notes'],
                'completed_at'     => $passed ? $task['completed_at'] : null,
            ]);

            $this->rooms->setHousekeepingStatus(
                (int) $task['room_id'],
                $passed ? 'INSPECTED' : 'DIRTY',
                $userId,
                $actorName
            );

            AuditLog::record($userId, 'HOUSEKEEPING_INSPECTED', 'housekeeping_task', $taskId, null, [
                'score'  => $score,
                'passed' => $passed,
            ]);

            return $this->one($taskId);
        });
    }

    /**
     * Post minibar consumption to the guest's folio.
     *
     * Three things happen together, so they share one transaction: the
     * consumption is recorded, the stock is decremented, and the guest is
     * charged. Recording a drink without charging for it is lost revenue;
     * charging without decrementing makes the stock count wrong.
     *
     * @param array<int, array{item_id:int, quantity:int}> $lines
     * @return array<string, mixed>
     */
    public function postMinibar(int $roomId, array $lines, ?int $taskId, int $userId): array
    {
        if ($lines === []) {
            throw new HttpException('Nothing to post.', 422);
        }

        return DB::transaction(function () use ($roomId, $lines, $taskId, $userId): array {
            $businessDate = SystemConfig::businessDate();

            $folio = DB::selectOne(
                "SELECT f.id, f.folio_number,
                        TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name
                   FROM reservation_rooms rr
                   JOIN reservations res ON res.id = rr.reservation_id
                   JOIN guests g         ON g.id = res.guest_id
                   JOIN folios f         ON f.reservation_id = res.id AND f.status = 'OPEN'
                  WHERE rr.room_id = ?
                    AND res.status = 'CHECKED_IN'
                    AND ? >= res.check_in AND ? < res.check_out
                  LIMIT 1",
                [$roomId, $businessDate, $businessDate]
            );

            if ($folio === null) {
                throw HttpException::conflict(
                    'No guest is in house in that room, so there is no folio to charge.'
                );
            }

            $room = DB::selectOne('SELECT room_number FROM rooms WHERE id = ?', [$roomId]);
            $total = 0.0;
            $posted = [];

            foreach ($lines as $line) {
                $itemId   = (int) $line['item_id'];
                $quantity = max(1, (int) ($line['quantity'] ?? 1));

                $item = DB::selectOne(
                    'SELECT id, name, sale_price FROM inventory_items WHERE id = ?',
                    [$itemId]
                );

                if ($item === null) {
                    throw HttpException::notFound('Inventory item ' . $itemId);
                }

                if ($item['sale_price'] === null) {
                    throw new HttpException(
                        $item['name'] . ' has no sale price and cannot be posted to a folio.',
                        422
                    );
                }

                $price = (float) $item['sale_price'];
                $lineTotal = $price * $quantity;
                $total += $lineTotal;

                $consumptionId = DB::insert('minibar_consumptions', [
                    'room_id'              => $roomId,
                    'item_id'              => $itemId,
                    'quantity'             => $quantity,
                    'price'                => $price,
                    'posted_to_folio'      => 1,
                    'housekeeping_task_id' => $taskId,
                    'recorded_by'          => $userId,
                ]);

                // Housekeeping stock carries the minibar par; take the drink
                // out of it so the reorder report stays honest.
                DB::statement(
                    "UPDATE stock_levels sl
                       JOIN inventory_locations il ON il.id = sl.location_id
                        SET sl.qty_on_hand = GREATEST(sl.qty_on_hand - ?, 0)
                      WHERE sl.item_id = ? AND il.name = 'Housekeeping'",
                    [$quantity, $itemId]
                );

                DB::insert('stock_movements', [
                    'item_id'        => $itemId,
                    'movement_type'  => 'ISSUE',
                    'qty'            => $quantity,
                    'unit_cost'      => $price,
                    'reference_type' => 'MINIBAR',
                    'reference_id'   => $consumptionId,
                    'notes'          => 'Minibar, room ' . ($room['room_number'] ?? $roomId),
                    'created_by'     => $userId,
                ]);

                $posted[] = [
                    'item'     => $item['name'],
                    'quantity' => $quantity,
                    'amount'   => round($lineTotal, 2),
                ];
            }

            $charge = $this->folios->postCharge(
                (int) $folio['id'],
                'MINIBAR',
                'Minibar - room ' . ($room['room_number'] ?? $roomId),
                round($total, 2),
                $userId,
                // Keyed on the task so a double tap on a mobile handset cannot
                // charge the guest twice for the same restock.
                $taskId !== null ? 'MINIBAR-TASK-' . $taskId : null
            );

            return [
                'folio'   => $charge['folio'],
                'guest'   => $folio['guest_name'],
                'total'   => round($total, 2),
                'lines'   => $posted,
                'duplicate' => $charge['duplicate'],
            ];
        });
    }

    /**
     * Items sellable from a minibar — those with a sale price.
     *
     * @return array<int, array<string, mixed>>
     */
    public function minibarItems(): array
    {
        return DB::select(
            "SELECT i.id, i.sku, i.name, i.sale_price,
                    COALESCE(sl.qty_on_hand, 0) AS stock_on_hand
               FROM inventory_items i
               LEFT JOIN stock_levels sl ON sl.item_id = i.id
                    AND sl.location_id = (SELECT id FROM inventory_locations
                                           WHERE name = 'Housekeeping' LIMIT 1)
              WHERE i.is_active = 1 AND i.sale_price IS NOT NULL
              ORDER BY i.name"
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function one(int $taskId): array
    {
        $rows = HousekeepingTask::board([]);

        foreach ($rows as $row) {
            if ((int) $row['id'] === $taskId) {
                return $row;
            }
        }

        return HousekeepingTask::findOrFail($taskId);
    }
}
