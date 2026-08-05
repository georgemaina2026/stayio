<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Purchasing;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Services\Purchasing\PurchaseService;

final class PurchaseController extends Controller
{
    public function __construct(
        private readonly PurchaseService $purchasing = new PurchaseService(),
    ) {
    }

    /** GET /api/purchase-orders[?status=] */
    public function index(Request $request): Response
    {
        return $this->collection($this->purchasing->listing($request->input('status')));
    }

    /** GET /api/purchase-orders/{id} */
    public function show(Request $request): Response
    {
        return $this->item($this->purchasing->detail($this->id($request)));
    }

    /** POST /api/purchase-orders */
    public function store(Request $request): Response
    {
        $input = $this->validate($request, [
            'vendor_id'         => 'required|int',
            'location_id'       => 'int',
            'expected_delivery' => 'string',
            'notes'             => 'string',
        ]);

        $lines = $request->input('lines');

        if (!is_array($lines) || $lines === []) {
            return Response::error('Add at least one line.', 422);
        }

        return Response::item(
            $this->purchasing->create($input, $lines, $this->actorId($request)),
            201
        );
    }

    /** PUT /api/purchase-orders/{id}/send */
    public function send(Request $request): Response
    {
        return $this->item($this->purchasing->send($this->id($request), $this->actorId($request)));
    }

    /**
     * POST /api/purchase-orders/{id}/receive
     *
     * Body: { received: [{ po_item_id, qty }] }
     *
     * Moves the stock and posts the payable in one transaction.
     */
    public function receive(Request $request): Response
    {
        $received = $request->input('received');

        if (!is_array($received) || $received === []) {
            return Response::error('Record at least one received line.', 422);
        }

        return Response::item($this->purchasing->receive(
            $this->id($request),
            $received,
            $this->actorId($request)
        ));
    }

    // -- Suppliers -----------------------------------------------------------

    /** GET /api/vendors */
    public function vendors(Request $request): Response
    {
        return $this->collection($this->purchasing->vendors());
    }

    /** POST /api/vendors */
    public function storeVendor(Request $request): Response
    {
        $input = $this->validate($request, [
            'name'           => 'required|string',
            'contact_person' => 'string',
            'phone'          => 'string',
            'email'          => 'string',
            'address'        => 'string',
            'payment_terms'  => 'string',
            'kra_pin'        => 'string',
        ]);

        return Response::item(
            $this->purchasing->saveVendor($input, null, $this->actorId($request)),
            201
        );
    }

    /** PUT /api/vendors/{id} */
    public function updateVendor(Request $request): Response
    {
        $input = $this->validate($request, [
            'name'           => 'required|string',
            'contact_person' => 'string',
            'phone'          => 'string',
            'email'          => 'string',
            'address'        => 'string',
            'payment_terms'  => 'string',
            'kra_pin'        => 'string',
        ]);

        return $this->item($this->purchasing->saveVendor(
            $input,
            $this->id($request),
            $this->actorId($request)
        ));
    }
}
