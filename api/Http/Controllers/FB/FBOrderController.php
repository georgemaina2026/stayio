<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\FB;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\Folio;
use Stayio\Services\FB\KitchenRoutingService;
use Stayio\Services\FB\OrderService;

/**
 * F&B orders: capture, amend, fire to the kitchen, settle.
 */
final class FBOrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orders = new OrderService(),
        private readonly KitchenRoutingService $routing = new KitchenRoutingService(),
    ) {
    }

    /**
     * GET /api/fb/orders[?status=&outlet_id=]
     */
    public function index(Request $request): Response
    {
        $outletId = $request->input('outlet_id');

        return $this->collection($this->orders->listing(
            $request->input('status'),
            $outletId !== null ? (int) $outletId : null
        ));
    }

    /**
     * GET /api/fb/orders/{id}
     */
    public function show(Request $request): Response
    {
        return $this->item($this->orders->detail($this->id($request)));
    }

    /**
     * POST /api/fb/orders
     *
     * Body: { outlet_id, order_type, table_number?, room_id?, items:[{menu_item_id, quantity}] }
     */
    public function store(Request $request): Response
    {
        $input = $this->validate($request, [
            'outlet_id'    => 'required|int',
            'order_type'   => 'string|in:DINE_IN,TAKEAWAY,ROOM_SERVICE,EVENT',
            'table_number' => 'string',
            'room_id'      => 'int',
            'guest_name'   => 'string',
            'covers'       => 'int',
        ]);

        $items = $request->input('items');

        if (!is_array($items) || $items === []) {
            return Response::error('Provide at least one item.', 422);
        }

        return Response::item(
            $this->orders->create($input, $items, $this->actorId($request)),
            201
        );
    }

    /**
     * POST /api/fb/orders/{id}/items
     */
    public function addItem(Request $request): Response
    {
        $items = $request->input('items');

        if (!is_array($items) || $items === []) {
            return Response::error('Provide at least one item.', 422);
        }

        return $this->item($this->orders->addItem(
            $this->id($request),
            $items,
            $this->actorId($request)
        ));
    }

    /**
     * DELETE /api/fb/orders/{id}/items/{itemId}
     */
    public function voidItem(Request $request): Response
    {
        $itemId = filter_var($request->route('itemId'), FILTER_VALIDATE_INT);

        if ($itemId === false) {
            return Response::error('Invalid item.', 422);
        }

        $reason = $request->input('reason');

        return $this->item($this->orders->voidItem(
            $this->id($request),
            (int) $itemId,
            is_string($reason) && $reason !== '' ? $reason : 'No reason given',
            $this->actorId($request)
        ));
    }

    /**
     * POST /api/fb/orders/{id}/send
     *
     * Fans the order out into one ticket per station involved.
     */
    public function sendToKitchen(Request $request): Response
    {
        $tickets = $this->routing->send($this->id($request), $this->actor($request));

        return $this->ok('Sent to kitchen', [
            'tickets' => $tickets,
            'count'   => count($tickets),
        ]);
    }

    /**
     * POST /api/fb/orders/{id}/settle
     *
     * Body: { method, folio_id? }
     */
    public function settle(Request $request): Response
    {
        $input = $this->validate($request, [
            'method'   => 'required|string|in:CASH,CARD,MOBILE_MONEY,ROOM_CHARGE,COMPLIMENTARY',
            'folio_id' => 'int',
        ]);

        return $this->item($this->orders->settle(
            $this->id($request),
            $input['method'],
            isset($input['folio_id']) ? (int) $input['folio_id'] : null,
            $this->actorId($request)
        ));
    }

    /**
     * GET /api/fb/room-lookup[?search=]
     *
     * In-house guests, for charging a bill to a room. Same source as the POS
     * bridge uses, so both agree on who is in house.
     */
    public function roomLookup(Request $request): Response
    {
        $search = $request->input('search');

        return $this->collection(Folio::inHouse(is_string($search) ? $search : null));
    }
}
