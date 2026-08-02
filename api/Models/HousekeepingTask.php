<?php

declare(strict_types=1);

namespace Stayio\Models;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class HousekeepingTask extends Model
{
    protected static string $table = 'housekeeping_tasks';

    protected static array $fillable = [
        'room_id', 'task_type', 'priority', 'assigned_to', 'status',
        'estimated_minutes', 'actual_minutes', 'inspection_score', 'photos',
        'task_date', 'started_at', 'completed_at', 'verified_by', 'verified_at', 'notes',
    ];

    /**
     * The board: tasks for a date, with the room and its occupancy context.
     *
     * A room attendant needs to know whether a room is a departure or a
     * stayover before they open the door — the work is different, and walking
     * in on a guest is the thing to avoid.
     *
     * @param array{date?: string, status?: string, assigned_to?: int, task_type?: string} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function board(array $filters = []): array
    {
        $where    = [];
        $bindings = [];

        if (!empty($filters['date'])) {
            $where[]    = 'h.task_date = ?';
            $bindings[] = $filters['date'];
        }

        if (!empty($filters['status'])) {
            $where[]    = 'h.status = ?';
            $bindings[] = $filters['status'];
        }

        if (!empty($filters['assigned_to'])) {
            $where[]    = 'h.assigned_to = ?';
            $bindings[] = (int) $filters['assigned_to'];
        }

        if (!empty($filters['task_type'])) {
            $where[]    = 'h.task_type = ?';
            $bindings[] = $filters['task_type'];
        }

        $clause       = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $businessDate = SystemConfig::businessDate();

        return DB::select(
            "SELECT h.*,
                    r.room_number, r.status AS room_status, r.housekeeping_status,
                    r.wing,
                    f.floor_number, f.name AS floor_name,
                    rt.name AS room_type_name,
                    u.full_name AS assigned_name,
                    v.full_name AS verified_name,
                    TIMESTAMPDIFF(MINUTE, h.started_at, NOW()) AS minutes_elapsed,
                    -- Whether the room is a departure today decides the job:
                    -- a full strip and remake, or a stayover service.
                    EXISTS (
                        SELECT 1 FROM reservation_rooms rr
                        JOIN reservations res ON res.id = rr.reservation_id
                        WHERE rr.room_id = r.id
                          AND res.status = 'CHECKED_IN'
                          AND res.check_out = ?
                    ) AS is_departure,
                    EXISTS (
                        SELECT 1 FROM reservation_rooms rr
                        JOIN reservations res ON res.id = rr.reservation_id
                        WHERE rr.room_id = r.id
                          AND res.status = 'CHECKED_IN'
                          AND ? >= res.check_in AND ? < res.check_out
                    ) AS is_occupied,
                    (SELECT COUNT(*) FROM minibar_consumptions mc
                      WHERE mc.housekeeping_task_id = h.id) AS minibar_lines
               FROM housekeeping_tasks h
               JOIN rooms r        ON r.id = h.room_id
               JOIN room_types rt  ON rt.id = r.room_type_id
               LEFT JOIN floors f  ON f.id = r.floor_id
               LEFT JOIN users u   ON u.id = h.assigned_to
               LEFT JOIN users v   ON v.id = h.verified_by
               {$clause}
              ORDER BY FIELD(h.priority,'URGENT','HIGH','NORMAL','LOW'),
                       f.floor_number, r.room_number",
            array_merge([$businessDate, $businessDate, $businessDate], $bindings)
        );
    }

    /**
     * Counts by status, for the board header.
     *
     * @return array<string, int>
     */
    public static function tally(string $date): array
    {
        $counts = array_fill_keys(['PENDING', 'IN_PROGRESS', 'COMPLETED', 'VERIFIED'], 0);

        foreach (DB::select(
            'SELECT status, COUNT(*) AS total FROM housekeeping_tasks
              WHERE task_date = ? GROUP BY status',
            [$date]
        ) as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        $counts['TOTAL'] = array_sum($counts);

        return $counts;
    }

    /**
     * Productivity per attendant, for the supervisor view.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function productivity(string $date): array
    {
        return DB::select(
            "SELECT u.id, u.full_name,
                    COUNT(*)                                                    AS assigned,
                    SUM(CASE WHEN h.status IN ('COMPLETED','VERIFIED') THEN 1 ELSE 0 END) AS finished,
                    ROUND(AVG(h.actual_minutes), 1)                             AS avg_minutes,
                    ROUND(AVG(h.inspection_score), 2)                           AS avg_score
               FROM housekeeping_tasks h
               JOIN users u ON u.id = h.assigned_to
              WHERE h.task_date = ?
              GROUP BY u.id, u.full_name
              ORDER BY finished DESC",
            [$date]
        );
    }

    /**
     * Room attendants, for the assignment picker.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function attendants(): array
    {
        return DB::select(
            "SELECT u.id, u.full_name, u.username,
                    (SELECT COUNT(*) FROM housekeeping_tasks h
                      WHERE h.assigned_to = u.id
                        AND h.task_date = ?
                        AND h.status IN ('PENDING','IN_PROGRESS')) AS open_tasks
               FROM users u
              WHERE u.is_active = 1 AND u.department = 'HOUSEKEEPING'
              ORDER BY u.full_name",
            [SystemConfig::businessDate()]
        );
    }
}
