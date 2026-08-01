<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Reservations;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\Reservation;
use Stayio\Models\SystemConfig;
use Stayio\Services\ReservationService;
use Stayio\Services\Rooms\AvailabilityService;

final class ReservationController extends Controller
{
    public function __construct(
        private readonly ReservationService $reservations = new ReservationService(),
        private readonly AvailabilityService $availability = new AvailabilityService(),
    ) {
    }

    /**
     * GET /api/reservations[?status=&from=&to=&search=]
     */
    public function index(Request $request): Response
    {
        $rows = Reservation::listing([
            'status' => $request->input('status'),
            'from'   => $request->input('from'),
            'to'     => $request->input('to'),
            'search' => $request->input('search'),
        ]);

        return $this->collection($rows);
    }

    /**
     * GET /api/reservations/{id}
     */
    public function show(Request $request): Response
    {
        $reservation = Reservation::detail($this->id($request));

        if ($reservation === null) {
            return Response::error('Reservation not found.', 404);
        }

        return $this->item($reservation);
    }

    /**
     * GET /api/frontdesk/summary
     *
     * Arrivals, departures, in-house and the two overdue lists for the business
     * date, in one call — the desk's opening screen.
     */
    public function summary(Request $request): Response
    {
        $date = $request->input('date');

        return Response::item(Reservation::daySheet(
            is_string($date) && $date !== '' ? $date : SystemConfig::businessDate()
        ));
    }

    /**
     * POST /api/reservations
     *
     * Body: { guest_id | guest:{...}, check_in, check_out, rooms:[{room_type_id, rate_plan_id?, room_id?}], ... }
     */
    public function store(Request $request): Response
    {
        $input = $this->validate($request, [
            'check_in'       => 'required|string',
            'check_out'      => 'required|string',
            'booking_source' => 'string|in:DIRECT,OTA,WALKIN,PHONE,AGENT',
            'num_adults'     => 'int',
            'num_children'   => 'int',
            'deposit_amount' => 'numeric',
        ]);

        $rooms = $request->input('rooms');

        if (!is_array($rooms) || $rooms === []) {
            return Response::error('Provide at least one room.', 422);
        }

        // Passed through unvalidated by the rule set because they are nested;
        // ReservationService checks them.
        $input['guest_id']         = $request->input('guest_id');
        $input['guest']            = $request->input('guest');
        $input['special_requests'] = $request->input('special_requests');
        $input['ota_reference']    = $request->input('ota_reference');

        return Response::item(
            $this->reservations->create($input, $rooms, $this->actorId($request)),
            201
        );
    }

    /**
     * PUT /api/reservations/{id}/assign
     *
     * Body: { reservation_room_id, room_id }
     */
    public function assignRoom(Request $request): Response
    {
        $input = $this->validate($request, [
            'reservation_room_id' => 'required|int',
            'room_id'             => 'required|int',
        ]);

        return $this->item($this->reservations->assignRoom(
            $this->id($request),
            $input['reservation_room_id'],
            $input['room_id'],
            $this->actorId($request)
        ));
    }

    /**
     * GET /api/reservations/{id}/assignable?room_type_id=
     *
     * Rooms free for the whole stay, for the assignment picker.
     */
    public function assignable(Request $request): Response
    {
        $id = $this->id($request);
        $reservation = Reservation::findOrFail($id);

        $roomTypeId = $request->input('room_type_id');

        if ($roomTypeId === null) {
            return Response::error('room_type_id is required.', 422);
        }

        return $this->collection($this->availability->assignableRooms(
            (int) $roomTypeId,
            (string) $reservation['check_in'],
            (string) $reservation['check_out']
        ));
    }

    /**
     * PUT /api/reservations/{id}/checkin
     */
    public function checkIn(Request $request): Response
    {
        return $this->item($this->reservations->checkIn($this->id($request), $this->actorId($request)));
    }

    /**
     * PUT /api/reservations/{id}/checkout
     *
     * `allow_outstanding` lets a manager release a guest with money still owed;
     * it is recorded on the audit entry.
     */
    public function checkOut(Request $request): Response
    {
        $allow = $request->input('allow_outstanding');

        return $this->item($this->reservations->checkOut(
            $this->id($request),
            $this->actorId($request),
            $allow === true || $allow === '1' || $allow === 1
        ));
    }

    /**
     * PUT /api/reservations/{id}/cancel
     */
    public function cancel(Request $request): Response
    {
        $input = $this->validate($request, ['reason' => 'required|string']);

        return $this->item($this->reservations->cancel(
            $this->id($request),
            $input['reason'],
            $this->actorId($request)
        ));
    }

    /**
     * PUT /api/reservations/{id}
     *
     * Attribute edits only. Status changes go through the dedicated
     * transitions, which enforce the rules and move inventory.
     */
    public function update(Request $request): Response
    {
        $id = $this->id($request);

        Reservation::findOrFail($id);

        $input = $this->validate($request, [
            'num_adults'       => 'int',
            'num_children'     => 'int',
            'special_requests' => 'string',
            'deposit_amount'   => 'numeric',
        ]);

        if ($input !== []) {
            Reservation::updateById($id, $input);
        }

        return $this->item(Reservation::detail($id));
    }
}
