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
