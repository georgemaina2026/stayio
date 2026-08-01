<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Reservations;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\Guest;

final class GuestController extends Controller
{
    /**
     * GET /api/guests[?search=]
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search');

        return $this->collection(Guest::search(is_string($search) ? $search : null));
    }

    /**
     * GET /api/guests/{id} — profile with stay history.
     */
    public function show(Request $request): Response
    {
        $guest = Guest::detail($this->id($request));

        if ($guest === null) {
            return Response::error('Guest not found.', 404);
        }

        return $this->item($guest);
    }

    /**
     * POST /api/guests
     */
    public function store(Request $request): Response
    {
        $input = $this->validate($request, [
            'first_name'    => 'required|string',
            'last_name'     => 'required|string',
            'email'         => 'string',
            'phone'         => 'string',
            'nationality'   => 'string',
            'id_type'       => 'string|in:PASSPORT,NATIONAL_ID,DRIVERS_LICENSE',
            'id_number'     => 'string',
            'date_of_birth' => 'string',
            'address'       => 'string',
            'vip_level'     => 'string|in:NONE,SILVER,GOLD,PLATINUM',
            'notes'         => 'string',
        ]);

        // A returning guest presenting the same document is matched rather than
        // duplicated, or their stay history and VIP status fragment across
        // records.
        $existing = Guest::findByDocument($input['id_type'] ?? null, $input['id_number'] ?? null);

        if ($existing !== null) {
            return Response::item(Guest::detail((int) $existing['id']), 200);
        }

        return Response::item(Guest::detail(Guest::create($input)), 201);
    }

    /**
     * PUT /api/guests/{id}
     */
    public function update(Request $request): Response
    {
        $id = $this->id($request);

        Guest::findOrFail($id);

        $input = $this->validate($request, [
            'first_name'    => 'string',
            'last_name'     => 'string',
            'email'         => 'string',
            'phone'         => 'string',
            'nationality'   => 'string',
            'id_type'       => 'string|in:PASSPORT,NATIONAL_ID,DRIVERS_LICENSE',
            'id_number'     => 'string',
            'date_of_birth' => 'string',
            'address'       => 'string',
            'vip_level'     => 'string|in:NONE,SILVER,GOLD,PLATINUM',
            'notes'         => 'string',
        ]);

        if ($input !== []) {
            Guest::updateById($id, $input);
        }

        return $this->item(Guest::detail($id));
    }
}
