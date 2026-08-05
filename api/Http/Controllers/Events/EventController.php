<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Events;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Services\Events\EventService;

final class EventController extends Controller
{
    public function __construct(
        private readonly EventService $events = new EventService(),
    ) {
    }

    /** GET /api/events[?status=] */
    public function index(Request $request): Response
    {
        return $this->collection($this->events->listing($request->input('status')));
    }

    /** GET /api/events/{id} */
    public function show(Request $request): Response
    {
        return $this->item($this->events->detail($this->id($request)));
    }

    /** GET /api/venues */
    public function venues(Request $request): Response
    {
        return $this->collection($this->events->venues());
    }

    /**
     * GET /api/venues/availability?venue_id=&date=&start=&end=[&exclude_event_id=]
     *
     * Answers the one question a coordinator actually asks: is this room free?
     */
    public function checkVenue(Request $request): Response
    {
        $input = $this->validate($request, [
            'venue_id' => 'required|int',
            'date'     => 'required|string',
            'start'    => 'required|string',
            'end'      => 'required|string',
        ]);

        $exclude = $request->input('exclude_event_id');

        $clash = $this->events->hasConflict(
            (int) $input['venue_id'],
            $input['date'],
            $input['start'],
            $input['end'],
            $exclude !== null && $exclude !== '' ? (int) $exclude : null
        );

        return Response::item([
            'available' => $clash === null,
            'conflict'  => $clash,
        ]);
    }

    /** POST /api/events */
    public function store(Request $request): Response
    {
        $input = $this->validate($request, [
            'event_name'      => 'required|string',
            'event_type'      => 'required|string|in:CONFERENCE,WEDDING,BANQUET,MEETING,EXHIBITION',
            'event_start'     => 'required|string',
            'event_end'       => 'string',
            'client_id'       => 'int',
            'expected_pax'    => 'int',
            'guaranteed_pax'  => 'int',
            'deposit_percent' => 'int',
        ]);

        $venues = $request->input('venues');

        if (!is_array($venues) || $venues === []) {
            return Response::error('Book at least one venue.', 422);
        }

        return Response::item($this->events->create($input, $venues, $this->actorId($request)), 201);
    }

    /** POST /api/events/{id}/beo */
    public function saveBeo(Request $request): Response
    {
        $lines = $request->input('lines');

        if (!is_array($lines) || $lines === []) {
            return Response::error('A BEO needs at least one line.', 422);
        }

        return Response::item($this->events->saveBeo(
            $this->id($request),
            $lines,
            $request->all(),
            $this->actorId($request)
        ), 201);
    }

    /** POST /api/events/{id}/deposits */
    public function generateDeposits(Request $request): Response
    {
        return $this->collection($this->events->generateDeposits(
            $this->id($request),
            $this->actorId($request)
        ));
    }

    /** POST /api/events/deposits/{id}/pay */
    public function payDeposit(Request $request): Response
    {
        $input = $this->validate($request, [
            'amount' => 'required|numeric',
            'method' => 'required|string|in:CASH,CREDIT_CARD,DEBIT_CARD,MOBILE_MONEY,BANK_TRANSFER',
        ]);

        return $this->item($this->events->recordDeposit(
            $this->id($request),
            (float) $input['amount'],
            $input['method'],
            $this->actorId($request)
        ));
    }

    /** PUT /api/events/{id}/confirm */
    public function confirm(Request $request): Response
    {
        return $this->item($this->events->confirm($this->id($request), $this->actorId($request)));
    }

    /** POST /api/events/{id}/charge */
    public function charge(Request $request): Response
    {
        return $this->item($this->events->chargeToFolio($this->id($request), $this->actorId($request)));
    }
}
