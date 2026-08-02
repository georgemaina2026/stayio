<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\FB;

use Stayio\Core\Controller;
use Stayio\Core\DB;
use Stayio\Core\Request;
use Stayio\Core\Response;

/**
 * The menu, as the ordering screens need it.
 */
final class FBMenuController extends Controller
{
    /**
     * GET /api/fb/menu[?outlet_id=&available=1]
     *
     * Each item carries the station it fires at, so an ordering client can warn
     * before sending an item that has nowhere to go.
     */
    public function index(Request $request): Response
    {
        $where    = ['1 = 1'];
        $bindings = [];

        if ($request->input('outlet_id')) {
            $where[]    = 'mi.outlet_id = ?';
            $bindings[] = (int) $request->input('outlet_id');
        }

        if ($request->input('available') === '1') {
            $where[] = 'mi.is_available = 1';
        }

        return $this->collection(DB::select(
            'SELECT mi.*,
                    mc.name AS category_name, mc.colour AS category_colour,
                    o.name  AS outlet_name,
                    ks.id   AS station_id, ks.name AS station_name, ks.code AS station_code
               FROM menu_items mi
               LEFT JOIN menu_categories mc ON mc.id = mi.category_id
               LEFT JOIN fb_outlets o       ON o.id = mi.outlet_id
               LEFT JOIN menu_item_stations mis ON mis.menu_item_id = mi.id AND mis.is_primary = 1
               LEFT JOIN kds_stations ks    ON ks.id = mis.station_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY mc.display_order, mi.display_order, mi.name',
            $bindings
        ));
    }

    /**
     * GET /api/fb/menu/categories[?outlet_id=]
     */
    public function categories(Request $request): Response
    {
        $bindings = [];
        $filter   = '';

        if ($request->input('outlet_id')) {
            $filter     = ' AND (mc.outlet_id = ? OR mc.outlet_id IS NULL)';
            $bindings[] = (int) $request->input('outlet_id');
        }

        return $this->collection(DB::select(
            'SELECT mc.*,
                    (SELECT COUNT(*) FROM menu_items mi
                      WHERE mi.category_id = mc.id AND mi.is_available = 1) AS item_count
               FROM menu_categories mc
              WHERE mc.is_active = 1' . $filter . '
              ORDER BY mc.display_order, mc.name',
            $bindings
        ));
    }

    /**
     * PUT /api/fb/menu/{id}/availability
     *
     * The eighty-six list: taking a dish off without editing the menu.
     */
    public function setAvailability(Request $request): Response
    {
        $id = $this->id($request);

        $input = $this->validate($request, ['is_available' => 'required|int']);

        DB::statement('UPDATE menu_items SET is_available = ? WHERE id = ?', [
            $input['is_available'] ? 1 : 0,
            $id,
        ]);

        return $this->ok($input['is_available'] ? 'Item is back on.' : 'Item marked sold out.');
    }
}
