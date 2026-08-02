<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\KDS;

use Stayio\Core\Controller;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Http\Resources\KDS\KDSTicketResource;
use Stayio\Models\KDS\KDSStation;
use Stayio\Models\KDS\KDSTicket;
use Stayio\Models\KDS\KDSTicketItem;
use Stayio\Services\KDS\TicketStateService;

/**
 * Kitchen Display endpoints. Every transition delegates to TicketStateService —
 * this class only maps HTTP verbs onto it.
 */
final class KDSController extends Controller
{
    public function __construct(
        private readonly TicketStateService $state = new TicketStateService(),
    ) {
    }

    /**
     * GET /api/kds/tickets[?station=1]
     */
    public function index(Request $request): Response
    {
        $station = $request->input('station');
        $station = $station === null ? null : (int) $station;

        $tickets = KDSTicket::activeForStation($station);

        foreach ($tickets as &$ticket) {
            $ticket['items'] = KDSTicketItem::forTicket((int) $ticket['id']);
        }
        unset($ticket);

        return Response::data(
            KDSTicketResource::collection($tickets),
            null
        )->withHeader('X-Station-Stats', $station === null
            ? '{}'
            : (string) json_encode(KDSStation::stats($station)));
    }

    /**
     * GET /api/kds/stations
     *
     * Stations with their live load, for the terminal's station picker.
     */
    public function stations(Request $request): Response
    {
        return Response::data(KDSStation::withLoad());
    }

    /**
     * GET /api/kds/expo
     *
     * The pass: every live ticket across all stations, with cross-station
     * progress, so whoever is running the pass can see when a whole order —
     * not just one station's part of it — is ready to go out.
     */
    public function expo(Request $request): Response
    {
        $rows = \Stayio\Core\DB::select(
            'SELECT * FROM kds_expo_view ORDER BY created_at'
        );

        // Group by order so the pass sees one card per table, not one per
        // station. A three-course order fans out into three tickets, and the
        // point of the pass is to put them back together.
        $orders = [];

        foreach ($rows as $row) {
            $orderId = (int) $row['fb_order_id'];

            if (!isset($orders[$orderId])) {
                $orders[$orderId] = [
                    'fb_order_id'  => $orderId,
                    'source_type'  => $row['source_type'],
                    'table_number' => $row['table_number'],
                    'room_number'  => $row['room_number'],
                    'guest_name'   => $row['guest_name'],
                    'server_name'  => $row['server_name'],
                    'priority'     => $row['priority'],
                    'created_at'   => $row['created_at'],
                    'elapsed_minutes' => (int) $row['elapsed_minutes'],
                    'total_items'  => 0,
                    'ready_items'  => 0,
                    'stations'     => [],
                ];
            }

            $orders[$orderId]['total_items'] += (int) $row['total_items'];
            $orders[$orderId]['ready_items'] += (int) $row['ready_items'];
            $orders[$orderId]['stations'][] = [
                'ticket_id'    => (int) $row['id'],
                'station_name' => $row['station_name'],
                'status'       => $row['ticket_status'],
                'total_items'  => (int) $row['total_items'],
                'ready_items'  => (int) $row['ready_items'],
            ];

            // ALLERGY outranks everything: if any station flagged it, the whole
            // order carries the flag at the pass.
            if ($row['priority'] === 'ALLERGY') {
                $orders[$orderId]['priority'] = 'ALLERGY';
            }
        }

        foreach ($orders as &$order) {
            $order['progress_pct'] = $order['total_items'] > 0
                ? (int) round(($order['ready_items'] / $order['total_items']) * 100)
                : 0;
            $order['is_complete'] = $order['total_items'] > 0
                && $order['ready_items'] === $order['total_items'];
        }
        unset($order);

        return Response::data(array_values($orders));
    }

    /**
     * PUT /api/kds/alerts/{id}/acknowledge
     *
     * A chef confirming they have seen an allergy alert. Recorded rather than
     * merely dismissed — who acknowledged, and when.
     */
    public function acknowledgeAlert(Request $request): Response
    {
        $id = $this->id($request);

        $affected = \Stayio\Core\DB::statement(
            "UPDATE kds_allergy_alerts
                SET alert_status = 'ACKNOWLEDGED', acknowledged_by = ?, acknowledged_at = NOW()
              WHERE id = ? AND alert_status = 'ACTIVE'",
            [$request->userId(), $id]
        );

        if ($affected === 0) {
            throw HttpException::conflict('That alert is no longer active.');
        }

        return $this->ok('Allergy alert acknowledged.');
    }

    /**
     * GET /api/kds/tickets/{id}
     */
    public function show(Request $request): Response
    {
        $ticket = KDSTicket::withItems($this->id($request));

        if ($ticket === null) {
            throw HttpException::notFound('Ticket ' . $this->id($request));
        }

        return $this->item(KDSTicketResource::make($ticket));
    }

    // --- Ticket transitions -------------------------------------------------

    /** PUT /api/kds/tickets/{id}/start */
    public function startTicket(Request $request): Response
    {
        return $this->ticketTransition($request, 'start');
    }

    /** PUT /api/kds/tickets/{id}/ready */
    public function readyTicket(Request $request): Response
    {
        return $this->ticketTransition($request, 'ready');
    }

    /** PUT /api/kds/tickets/{id}/bump */
    public function bumpTicket(Request $request): Response
    {
        return $this->ticketTransition($request, 'bump');
    }

    /** PUT /api/kds/tickets/{id}/recall */
    public function recallTicket(Request $request): Response
    {
        return $this->ticketTransition($request, 'recall');
    }

    // --- Item transitions ---------------------------------------------------

    /** PUT /api/kds/items/{id}/start */
    public function startItem(Request $request): Response
    {
        return $this->itemTransition($request, 'start');
    }

    /** PUT /api/kds/items/{id}/ready */
    public function readyItem(Request $request): Response
    {
        return $this->itemTransition($request, 'ready');
    }

    /** PUT /api/kds/items/{id}/void */
    public function voidItem(Request $request): Response
    {
        return $this->itemTransition($request, 'void');
    }

    // ------------------------------------------------------------------------

    private function ticketTransition(Request $request, string $action): Response
    {
        $ticket = $this->state->transitionTicket(
            $this->id($request),
            $action,
            $this->actor($request)
        );

        return $this->item(KDSTicketResource::make($ticket));
    }

    private function itemTransition(Request $request, string $action): Response
    {
        $ticket = $this->state->transitionItem(
            $this->id($request),
            $action,
            $this->actor($request)
        );

        return $this->item(KDSTicketResource::make($ticket));
    }
}
