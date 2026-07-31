<?php
// api/kds/stream.php
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no'); // Disable Nginx buffering

$stationId = $_GET['station'] ?? null;
$lastEventId = $_SERVER['HTTP_LAST_EVENT_ID'] ?? 0;

if (!$stationId) {
    echo "event: error\ndata: Missing station\n\n";
    exit;
}

// Disable time limit for long-running connection
set_time_limit(0);
ob_implicit_flush(true);

while (true) {
    // Check for new/updated tickets since last event
    $tickets = fetchUpdatedTickets($stationId, $lastEventId);
    
    if (!empty($tickets)) {
        $lastEventId = max(array_column($tickets, 'last_modified'));
        
        echo "id: " . $lastEventId . "\n";
        echo "event: ticket-update\n";
        echo "data: " . json_encode([
            'timestamp' => time(),
            'station' => $stationId,
            'tickets' => $tickets,
            'stats' => getStationStats($stationId)
        ]) . "\n\n";
    }
    
    // Heartbeat every 15 seconds to keep connection alive
    echo ":heartbeat\n\n";
    
    if (connection_aborted()) break;
    
    sleep(2); // Poll DB every 2 seconds
}

function fetchUpdatedTickets($stationId, $sinceId) {
    $pdo = getPDO();
    $stmt = $pdo->prepare("
        SELECT 
            kt.*,
            TIMESTAMPDIFF(MINUTE, kt.created_at, NOW()) as elapsed_minutes,
            TIMESTAMPDIFF(MINUTE, kt.started_at, NOW()) as cooking_minutes,
            (SELECT JSON_ARRAYAGG(
                JSON_OBJECT(
                    'id', kti.id,
                    'name', kti.menu_item_name,
                    'qty', kti.quantity,
                    'instructions', kti.special_instructions,
                    'course', kti.course,
                    'status', kti.status,
                    'started_at', kti.started_at,
                    'ready_at', kti.ready_at
                )
            ) FROM kds_ticket_items kti 
            WHERE kti.kds_ticket_id = kt.id 
            AND kti.status != 'VOIDED') as items
        FROM kds_tickets kt
        WHERE kt.station_id = ? 
        AND kt.status IN ('NEW','PREPARING','READY')
        AND kt.id > ?
        ORDER BY 
            FIELD(kt.priority, 'ALLERGY','RUSH','VIP','NORMAL'),
            kt.created_at ASC
    ");
    $stmt->execute([$stationId, $sinceId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getStationStats($stationId) {
    $pdo = getPDO();
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_active,
            SUM(CASE WHEN status = 'NEW' THEN 1 ELSE 0 END) as new_count,
            SUM(CASE WHEN status = 'PREPARING' THEN 1 ELSE 0 END) as prep_count,
            SUM(CASE WHEN status = 'READY' THEN 1 ELSE 0 END) as ready_count,
            AVG(TIMESTAMPDIFF(MINUTE, created_at, 
                COALESCE(ready_at, NOW()))) as avg_prep_time
        FROM kds_tickets
        WHERE station_id = ? AND status IN ('NEW','PREPARING','READY')
    ");
    $stmt->execute([$stationId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}
?>