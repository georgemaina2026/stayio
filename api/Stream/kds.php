<?php
/**
 * Server-sent events feed for the KDS terminals.
 *
 * Moved from api/kds/stream.php. Deliberately outside the router: this holds
 * the connection open and flushes repeatedly, which the single-response
 * lifecycle in Core\Response cannot model.
 *
 * GET /api/Stream/kds.php?station=1
 */

declare(strict_types=1);

use Stayio\Http\Resources\KDS\KDSTicketResource;
use Stayio\Models\KDS\KDSStation;
use Stayio\Models\KDS\KDSTicket;
use Stayio\Models\KDS\KDSTicketItem;

require dirname(__DIR__) . '/bootstrap.php';

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no'); // Disable Nginx buffering

$stationId = filter_input(INPUT_GET, 'station', FILTER_VALIDATE_INT);

if (!$stationId) {
    echo "event: error\ndata: Missing or invalid station\n\n";
    exit;
}

set_time_limit(0);
ignore_user_abort(false);

if (ob_get_level() > 0) {
    ob_end_flush();
}
ob_implicit_flush(true);

/*
 * The original polled on kds_tickets.id > lastEventId, which meant a ticket
 * that changed status was never re-sent — the screen would show NEW for ever.
 * kds_audit_log grows on every transition, so its max id is a true watermark
 * for "something about this station changed".
 */
$lastEventId = (int) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? 0);

$heartbeatEvery = 15;   // seconds
$pollEvery      = 2;    // seconds
$sinceHeartbeat = 0;

while (!connection_aborted()) {
    $watermark = currentWatermark($stationId);

    if ($watermark > $lastEventId) {
        $lastEventId = $watermark;

        $tickets = KDSTicket::activeForStation($stationId);

        foreach ($tickets as &$ticket) {
            $ticket['items'] = KDSTicketItem::forTicket((int) $ticket['id']);
        }
        unset($ticket);

        echo 'id: ' . $lastEventId . "\n";
        echo "event: ticket-update\n";
        echo 'data: ' . json_encode([
            'timestamp' => time(),
            'station'   => $stationId,
            'tickets'   => KDSTicketResource::collection($tickets),
            'stats'     => KDSStation::stats($stationId),
        ], JSON_UNESCAPED_SLASHES) . "\n\n";
    }

    $sinceHeartbeat += $pollEvery;

    if ($sinceHeartbeat >= $heartbeatEvery) {
        echo ":heartbeat\n\n";
        $sinceHeartbeat = 0;
    }

    sleep($pollEvery);
}

/**
 * Highest audit-log id touching this station. Cheap: one indexed join.
 */
function currentWatermark(int $stationId): int
{
    $row = \Stayio\Core\DB::selectOne(
        'SELECT COALESCE(MAX(al.id), 0) AS watermark
         FROM kds_audit_log al
         JOIN kds_tickets kt ON kt.id = al.kds_ticket_id
         WHERE kt.station_id = ?',
        [$stationId]
    );

    return (int) ($row['watermark'] ?? 0);
}
