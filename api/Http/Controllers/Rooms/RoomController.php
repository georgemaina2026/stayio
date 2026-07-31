<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Rooms;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\Room;
use Stayio\Services\RoomStatusService;

/**
 * Room inventory and status.
 *
 * The frontend referenced this controller from app/controller/Rooms.js and
 * app/view/rooms/*, but it had never been written.
 */
final class RoomController extends Controller
{
    public function __construct(
        private readonly RoomStatusService $status = new RoomStatusService(),
    ) {
    }

    /**
     * GET /api/rooms
     *
     * Supports ?status, ?housekeeping_status, ?room_type_id, ?floor_id, ?search.
     * Returns the status tile counts alongside the rows, so the grid and its
     * summary header stay consistent — fetching them separately would let the
     * two disagree.
     */
    public function index(Request $request): Response
    {
        $rooms = Room::listing([
            'status'              => $request->input('status'),
            'housekeeping_status' => $request->input('housekeeping_status'),
            'room_type_id'        => $request->input('room_type_id'),
            'floor_id'            => $request->input('floor_id'),
            'search'              => $request->input('search'),
            'include_inactive'    => $request->input('include_inactive') === '1',
        ]);

        return Response::data($rooms, count($rooms))
            ->withHeader('X-Room-Stats', (string) json_encode(Room::statusCounts()));
    }

    /**
     * GET /api/rooms/{id}
     */
    public function show(Request $request): Response
    {
        return $this->item(Room::detail($this->id($request)) ?? Room::findOrFail($this->id($request)));
    }

    /**
     * POST /api/rooms
     */
    public function store(Request $request): Response
    {
        $input = $this->validate($request, [
            'room_number'       => 'required|string',
            'room_type_id'      => 'required|int',
            'floor_id'          => 'int',
            'wing'              => 'string',
            'is_smoking'        => 'int',
            'day_use_max_hours' => 'int',
            'notes'             => 'string',
        ]);

        $id = Room::create($input);

        return Response::item(Room::detail($id), 201);
    }

    /**
     * PUT /api/rooms/{id}
     *
     * Attribute edits only. Status changes go through updateStatus, which
     * enforces the transition rules; allowing status here would let a caller
     * sidestep them.
     */
    public function update(Request $request): Response
    {
        $id = $this->id($request);

        Room::findOrFail($id);

        $input = $this->validate($request, [
            'room_number'       => 'string',
            'room_type_id'      => 'int',
            'floor_id'          => 'int',
            'wing'              => 'string',
            'is_smoking'        => 'int',
            'is_active'         => 'int',
            'day_use_max_hours' => 'int',
            'adjoining_room_id' => 'int',
            'notes'             => 'string',
        ]);

        if ($input !== []) {
            Room::updateById($id, $input);
        }

        return $this->item(Room::detail($id));
    }

    /**
     * PUT /api/rooms/{id}/status
     *
     * Accepts `status` (front office), `housekeeping_status`, or both.
     */
    public function updateStatus(Request $request): Response
    {
        $id = $this->id($request);

        $input = $this->validate($request, [
            'status'              => 'string|in:' . implode(',', Room::STATUSES),
            'housekeeping_status' => 'string|in:' . implode(',', Room::HOUSEKEEPING_STATUSES),
            'notes'               => 'string',
        ]);

        if (!isset($input['status']) && !isset($input['housekeeping_status'])) {
            return Response::error('Provide status, housekeeping_status, or both.', 422);
        }

        $actor   = $this->actor($request);
        $userId  = $request->userId();
        $updated = null;

        if (isset($input['status'])) {
            $updated = $this->status->setStatus(
                $id,
                $input['status'],
                $userId,
                $actor,
                $input['notes'] ?? null
            );
        }

        if (isset($input['housekeeping_status'])) {
            $updated = $this->status->setHousekeepingStatus(
                $id,
                $input['housekeeping_status'],
                $userId,
                $actor
            );
        }

        return $this->item($updated);
    }

    /**
     * GET /api/room-types
     */
    public function types(Request $request): Response
    {
        $types = Room::types();

        // amenities is a JSON column; decode it so the client is not left
        // parsing a string out of a JSON response.
        foreach ($types as &$type) {
            $decoded = json_decode((string) ($type['amenities'] ?? '[]'), true);
            $type['amenities'] = is_array($decoded) ? $decoded : [];
        }
        unset($type);

        return $this->collection($types);
    }

    /**
     * GET /api/floors
     */
    public function floors(Request $request): Response
    {
        return $this->collection(Room::floors());
    }
}
