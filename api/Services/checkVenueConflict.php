<?php
public function checkVenueConflict(int $venueId, string $date, string $start, string $end, ?int $excludeEventId = null): bool {
    $sql = "
        SELECT COUNT(*) as conflicts
        FROM event_venues ev
        JOIN events e ON ev.event_id = e.id
        WHERE ev.venue_id = ?
        AND ev.usage_date = ?
        AND e.status NOT IN ('CANCELLED', 'COMPLETED')
        AND (
            (ev.start_time < ? AND ev.end_time > ?) OR
            (ev.start_time >= ? AND ev.start_time < ?)
        )
    ";
    $params = [$venueId, $date, $end, $start, $start, $end];
    
    if ($excludeEventId) {
        $sql .= " AND e.id != ?";
        $params[] = $excludeEventId;
    }
    
    $result = DB::selectOne($sql, $params);
    return $result->conflicts === 0;
}