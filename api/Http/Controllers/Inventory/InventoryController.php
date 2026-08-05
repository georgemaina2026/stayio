<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Inventory;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Services\Inventory\StockService;

final class InventoryController extends Controller
{
    public function __construct(
        private readonly StockService $stock = new StockService(),
    ) {
    }

    /**
     * GET /api/inventory/stock[?location_id=&category_id=&low_only=1&search=]
     *
     * Summary travels on a header with the rows, so the tiles and the grid can
     * never describe different moments.
     */
    public function stock(Request $request): Response
    {
        $rows = $this->stock->levels([
            'location_id' => $request->input('location_id'),
            'category_id' => $request->input('category_id'),
            'low_only'    => $request->input('low_only') === '1',
            'search'      => $request->input('search'),
        ]);

        return Response::data($rows, count($rows))
            ->withHeader('X-Stock-Stats', (string) json_encode($this->stock->summary()));
    }

    /**
     * GET /api/inventory/low-stock
     */
    public function lowStock(Request $request): Response
    {
        return $this->collection($this->stock->levels(['low_only' => true]));
    }

    /**
     * GET /api/inventory/items
     */
    public function items(Request $request): Response
    {
        return $this->collection($this->stock->items());
    }

    /**
     * GET /api/inventory/locations
     */
    public function locations(Request $request): Response
    {
        return $this->collection($this->stock->locations());
    }

    /**
     * GET /api/inventory/categories
     */
    public function categories(Request $request): Response
    {
        return $this->collection($this->stock->categories());
    }

    /**
     * GET /api/inventory/movements[?item_id=]
     */
    public function movements(Request $request): Response
    {
        $itemId = $request->input('item_id');

        return $this->collection($this->stock->movements(
            $itemId !== null && $itemId !== '' ? (int) $itemId : null
        ));
    }

    /**
     * POST /api/inventory/movements
     *
     * Body: { movement_type, item_id, qty, from_location_id?, to_location_id?,
     *         unit_cost?, notes? }
     */
    public function move(Request $request): Response
    {
        $input = $this->validate($request, [
            'movement_type'    => 'required|string|in:RECEIPT,ISSUE,TRANSFER,ADJUSTMENT,WASTE,RETURN',
            'item_id'          => 'required|int',
            'qty'              => 'required|numeric',
            'from_location_id' => 'int',
            'to_location_id'   => 'int',
            'unit_cost'        => 'numeric',
            'notes'            => 'string',
        ]);

        return Response::item($this->stock->move($input, $this->actorId($request)), 201);
    }
}
