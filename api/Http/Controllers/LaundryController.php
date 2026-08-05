<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Services\LaundryService;

final class LaundryController extends Controller
{
    public function __construct(
        private readonly LaundryService $laundry = new LaundryService(),
    ) {
    }

    /** GET /api/laundry/orders[?status=&type=] */
    public function index(Request $request): Response
    {
        return $this->collection($this->laundry->listing(
            $request->input('status'),
            $request->input('type')
        ));
    }

    /** GET /api/laundry/orders/{id} */
    public function show(Request $request): Response
    {
        return $this->item($this->laundry->detail($this->id($request)));
    }

    /** GET /api/laundry/items — the price list. */
    public function priceList(Request $request): Response
    {
        return $this->collection($this->laundry->priceList());
    }

    /** POST /api/laundry/orders */
    public function store(Request $request): Response
    {
        $input = $this->validate($request, [
            'order_type' => 'required|string|in:GUEST,HOUSEKEEPING,RESTAURANT,STAFF',
            'room_id'    => 'int',
            'guest_id'   => 'int',
            'is_express' => 'int',
        ]);

        $lines = $request->input('lines');

        if (!is_array($lines) || $lines === []) {
            return Response::error('Add at least one item.', 422);
        }

        return Response::item($this->laundry->create($input, $lines, $this->actorId($request)), 201);
    }

    /**
     * PUT /api/laundry/orders/{id}/status
     *
     * Body: { status }. Delivery is what posts a guest order to the folio.
     */
    public function advance(Request $request): Response
    {
        $input = $this->validate($request, [
            'status' => 'required|string|in:WASHING,PRESSING,READY,DELIVERED,CANCELLED',
        ]);

        return $this->item($this->laundry->advance(
            $this->id($request),
            $input['status'],
            $this->actorId($request)
        ));
    }
}
