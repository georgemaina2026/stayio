<?php

declare(strict_types=1);

namespace Stayio\Models\KDS;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class KDSStation extends Model
{
    protected static string $table = 'kds_stations';

    protected static array $fillable = [
        'name', 'code', 'display_order', 'target_minutes',
        'warning_minutes', 'critical_minutes', 'printer_ip', 'is_active',
    ];

    /**
     * Throughput figures for the station header.
     *
     * @return array<string, mixed>
     */
    public static function stats(int $stationId): array
    {
        $row = DB::selectOne(
            "SELECT
                 COUNT(*)                                              AS total_active,
                 SUM(CASE WHEN status = 'NEW'       THEN 1 ELSE 0 END) AS new_count,
                 SUM(CASE WHEN status = 'PREPARING' THEN 1 ELSE 0 END) AS prep_count,
                 SUM(CASE WHEN status = 'READY'     THEN 1 ELSE 0 END) AS ready_count,
                 AVG(TIMESTAMPDIFF(MINUTE, created_at, COALESCE(ready_at, NOW()))) AS avg_prep_time
             FROM kds_tickets
             WHERE station_id = ? AND status IN ('NEW','PREPARING','READY')",
            [$stationId]
        );

        return $row ?? [
            'total_active' => 0,
            'new_count'    => 0,
            'prep_count'   => 0,
            'ready_count'  => 0,
            'avg_prep_time' => null,
        ];
    }

    /**
     * Active stations with their live load, for the station picker.
     *
     * EXPO is included: the pass is a station in the UI even though it owns no
     * items of its own, because that is where a whole order is judged ready.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function withLoad(): array
    {
        return DB::select(
            "SELECT s.*,
                    (SELECT COUNT(*) FROM kds_tickets t
                      WHERE t.station_id = s.id
                        AND t.status IN ('NEW','PREPARING','READY')) AS active_tickets,
                    (SELECT COUNT(*) FROM kds_tickets t
                      WHERE t.station_id = s.id AND t.status = 'NEW') AS new_tickets,
                    (SELECT COUNT(*) FROM kds_tickets t
                      WHERE t.station_id = s.id
                        AND t.status IN ('NEW','PREPARING')
                        AND TIMESTAMPDIFF(MINUTE, t.created_at, NOW()) >= s.critical_minutes
                    ) AS overdue_tickets
               FROM kds_stations s
              WHERE s.is_active = 1
              ORDER BY s.display_order, s.name"
        );
    }
}
