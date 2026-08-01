<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Rooms;

use Stayio\Core\Controller;
use Stayio\Core\DB;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\SystemConfig;
use Stayio\Services\Rooms\AvailabilityService;

final class AvailabilityController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availability = new AvailabilityService(),
    ) {
    }

    /**
     * GET /api/availability?from=&to=
     *
     * The nightly inventory grid: one row per room type per date.
     */
    public function index(Request $request): Response
    {
        $from = $request->input('from') ?: SystemConfig::businessDate();
        $to   = $request->input('to') ?: date('Y-m-d', strtotime($from . ' +14 days'));

        return $this->collection(DB::select(
            'SELECT ac.*, rt.code AS room_type_code, rt.name AS room_type_name,
                    GREATEST(ac.total_rooms - ac.sold_rooms, 0) AS available,
                    COALESCE(ac.rate_override, rt.base_rate) AS effective_rate
               FROM availability_controls ac
               JOIN room_types rt ON rt.id = ac.room_type_id
              WHERE ac.control_date >= ? AND ac.control_date <= ?
                AND rt.is_active = 1
              ORDER BY ac.control_date, rt.base_rate',
            [$from, $to]
        ));
    }

    /**
     * GET /api/availability/search?check_in=&check_out=&rooms=&guests=
     *
     * What can actually be sold for a stay, with resolved rates. This is what
     * the booking screen calls.
     */
    public function search(Request $request): Response
    {
        $input = $this->validate($request, [
            'check_in'  => 'required|string',
            'check_out' => 'required|string',
            'rooms'     => 'int',
            'guests'    => 'int',
        ]);

        // Opens inventory for dates beyond the seeded horizon, so a booking far
        // ahead reports its real availability rather than "no inventory open".
        $this->availability->ensureInventory($input['check_in'], $input['check_out']);

        return $this->collection($this->availability->searchAll(
            $input['check_in'],
            $input['check_out'],
            (int) ($input['rooms'] ?? 1),
            isset($input['guests']) ? (int) $input['guests'] : null
        ));
    }

    /**
     * PUT /api/availability
     *
     * Adjust one night: stop-sell, an inventory override or a rate override.
     */
    public function update(Request $request): Response
    {
        $input = $this->validate($request, [
            'room_type_id' => 'required|int',
            'control_date' => 'required|string',
            'total_rooms'  => 'int',
            'stop_sell'    => 'int',
            'rate_override' => 'numeric',
        ]);

        $values = array_intersect_key($input, array_flip(['total_rooms', 'stop_sell', 'rate_override']));

        if ($values === []) {
            return Response::error('Nothing to update.', 422);
        }

        $assignments = [];
        $bindings    = [];

        foreach ($values as $column => $value) {
            $assignments[] = $column . ' = ?';
            $bindings[]    = $value;
        }

        $bindings[] = $input['room_type_id'];
        $bindings[] = $input['control_date'];

        $affected = DB::statement(
            'UPDATE availability_controls SET ' . implode(', ', $assignments)
            . ' WHERE room_type_id = ? AND control_date = ?',
            $bindings
        );

        if ($affected === 0) {
            return Response::error('No inventory row for that room type and date.', 404);
        }

        return $this->ok('Availability updated.');
    }
}
