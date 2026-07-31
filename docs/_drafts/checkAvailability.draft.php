<?php

public function checkAvailability(int $roomTypeId, string $checkIn, string $checkOut, int $roomsNeeded = 1): array {
    $nights = (new DateTime($checkIn))->diff(new DateTime($checkOut))->days;
    
    $sql = "
        SELECT 
            ac.control_date,
            ac.total_rooms - ac.sold_rooms as available,
            ac.stop_sell,
            COALESCE(ac.rate_override, rp.base_rate) as rate,
            ac.min_stay_override as min_stay,
            ac.max_stay_override as max_stay
        FROM availability_controls ac
        JOIN rate_plans rp ON rp.room_type_id = ac.room_type_id
        WHERE ac.room_type_id = ?
        AND ac.control_date >= ? AND ac.control_date < ?
        AND (ac.stop_sell = FALSE OR ac.stop_sell IS NULL)
        HAVING available >= ?
        ORDER BY ac.control_date
    ";
    
    $results = DB::select($sql, [$roomTypeId, $checkIn, $checkOut, $roomsNeeded]);
    
    $isAvailable = count($results) === $nights;
    $totalRate = array_sum(array_column($results, 'rate')) * $roomsNeeded;
    
    return [
        'available' => $isAvailable,
        'nights' => $nights,
        'nightly_breakdown' => $results,
        'total_rate' => $totalRate,
        'restrictions' => [
            'min_stay' => max(array_column($results, 'min_stay')),
            'max_stay' => min(array_column($results, 'max_stay'))
        ]
    ];
}