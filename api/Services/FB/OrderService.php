<?php

declare(strict_types=1);

namespace Stayio\Services\FB;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;

/**
 * F&B order capture and settlement.
 *
 * Totals are always recalculated from the lines here, never taken from the
 * client. A till that sends its own total is a till that can be made to send
 * the wrong one.
 */
final class OrderService
{
    /**
     * Create an order with its lines.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{menu_item_id:int, quantity?:int, special_instructions?:string}> $items
     * @return array<string, mixed>
     */
    public function create(array $data, array $items, int $userId): array
    {
        if ($items === []) {
            throw new HttpException('An order needs at least one item.', 422);
        }

        return DB::transaction(function () use ($data, $items, $userId): array {
            $outletId = (int) $data['outlet_id'];

            $outlet = DB::selectOne('SELECT * FROM fb_outlets WHERE id = ?', [$outletId]);

            if ($outlet === null) {
                throw HttpException::notFound('Outlet ' . $outletId);
            }

            $orderId = DB::insert('fb_orders', [
                'order_number'   => $this->nextOrderNumber(),
                'outlet_id'      => $outletId,
                'order_type'     => $data['order_type'] ?? 'DINE_IN',
                'room_id'        => $data['room_id'] ?? null,
                'reservation_id' => $data['reservation_id'] ?? null,
                'folio_id'       => $data['folio_id'] ?? null,
                'table_number'   => $data['table_number'] ?? null,
                'guest_name'     => $data['guest_name'] ?? null,
                'covers'         => (int) ($data['covers'] ?? 1),
                'status'         => 'OPEN',
                'server_id'      => $data['server_id'] ?? $userId,
                'created_by'     => $userId,
            ]);

            $this->addItems($orderId, $items, $outlet);
            $this->recalculate($orderId);

            AuditLog::record($userId, 'FB_ORDER_CREATED', 'fb_order', $orderId);

            return $this->detail($orderId);
        });
    }

    /**
     * Append lines to an open order.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function addItem(int $orderId, array $items, int $userId): array
    {
        return DB::transaction(function () use ($orderId, $items, $userId): array {
            $order = DB::selectOne('SELECT * FROM fb_orders WHERE id = ? FOR UPDATE', [$orderId]);

            if ($order === null) {
                throw HttpException::notFound('Order ' . $orderId);
            }

            if (in_array($order['status'], ['PAID', 'CANCELLED'], true)) {
                throw HttpException::conflict('That order is closed.');
            }

            $outlet = DB::selectOne('SELECT * FROM fb_outlets WHERE id = ?', [(int) $order['outlet_id']]);

            $this->addItems($orderId, $items, $outlet ?? []);
            $this->recalculate($orderId);

            return $this->detail($orderId);
        });
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $outlet
     */
    private function addItems(int $orderId, array $items, array $outlet): void
    {
        foreach ($items as $item) {
            $menuItem = DB::selectOne(
                'SELECT * FROM menu_items WHERE id = ?',
                [(int) $item['menu_item_id']]
            );

            if ($menuItem === null) {
                throw HttpException::notFound('Menu item ' . $item['menu_item_id']);
            }

            if (!$menuItem['is_available']) {
                throw HttpException::conflict($menuItem['name'] . ' is sold out.');
            }

            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $unit     = (float) $menuItem['price'];
            $lineNet  = $unit * $quantity;

            // Tax falls back item -> outlet -> property, so a zero-rated item
            // stays zero-rated without every outlet having to restate it.
            $taxRate = $menuItem['tax_rate'] !== null
                ? (float) $menuItem['tax_rate']
                : (float) ($outlet['tax_rate'] ?? SystemConfig::taxRate());

            $tax = round($lineNet * $taxRate / 100, 2);

            DB::insert('fb_order_items', [
                'order_id'             => $orderId,
                'menu_item_id'         => (int) $menuItem['id'],
                // Name and price are copied so a reprinted bill matches what
                // the guest was charged, even after the menu is repriced.
                'item_name'            => $menuItem['name'],
                'quantity'             => $quantity,
                'unit_price'           => $unit,
                'tax_amount'           => $tax,
                'line_total'           => round($lineNet + $tax, 2),
                'special_instructions' => $item['special_instructions'] ?? null,
                'course'               => $menuItem['course'] ?? 'MAIN',
                'status'               => 'PENDING',
            ]);
        }
    }

    /**
     * Recompute the order header from its lines.
     */
    public function recalculate(int $orderId): void
    {
        $totals = DB::selectOne(
            "SELECT COALESCE(SUM(unit_price * quantity), 0) AS net,
                    COALESCE(SUM(tax_amount), 0)            AS tax,
                    COALESCE(SUM(discount_amount), 0)       AS discount
               FROM fb_order_items
              WHERE order_id = ? AND status <> 'VOIDED'",
            [$orderId]
        ) ?? ['net' => 0, 'tax' => 0, 'discount' => 0];

        $net      = (float) $totals['net'];
        $tax      = (float) $totals['tax'];
        $discount = (float) $totals['discount'];

        DB::update('fb_orders', [
            'subtotal'       => round($net, 2),
            'tax_total'      => round($tax, 2),
            'discount_total' => round($discount, 2),
            'total'          => round($net + $tax - $discount, 2),
        ], 'id = :where_id', ['where_id' => $orderId]);
    }

    /**
     * Void a line. The row is kept with status VOIDED rather than deleted, so
     * the void is visible to anyone reconciling the shift.
     */
    public function voidItem(int $orderId, int $itemId, string $reason, int $userId): array
    {
        return DB::transaction(function () use ($orderId, $itemId, $reason, $userId): array {
            DB::update('fb_order_items', [
                'status'      => 'VOIDED',
                'voided_by'   => $userId,
                'void_reason' => $reason,
            ], 'id = :where_id AND order_id = :where_order', [
                'where_id'    => $itemId,
                'where_order' => $orderId,
            ]);

            $this->recalculate($orderId);

            AuditLog::record($userId, 'FB_ITEM_VOIDED', 'fb_order', $orderId, null, [
                'item_id' => $itemId,
                'reason'  => $reason,
            ]);

            return $this->detail($orderId);
        });
    }

    /**
     * Settle an order.
     *
     * ROOM_CHARGE posts a debit to the guest's folio instead of taking money at
     * the till — the same idempotency rule as the POS bridge applies, keyed on
     * the order number.
     */
    public function settle(int $orderId, string $method, ?int $folioId, int $userId): array
    {
        return DB::transaction(function () use ($orderId, $method, $folioId, $userId): array {
            $order = DB::selectOne('SELECT * FROM fb_orders WHERE id = ? FOR UPDATE', [$orderId]);

            if ($order === null) {
                throw HttpException::notFound('Order ' . $orderId);
            }

            if ($order['status'] === 'PAID') {
                throw HttpException::conflict('That order is already settled.');
            }

            if ($method === 'ROOM_CHARGE') {
                if ($folioId === null) {
                    throw new HttpException('Charging to a room needs a folio.', 422);
                }

                (new \Stayio\Services\FolioService())->postCharge(
                    $folioId,
                    'F&B',
                    $order['order_number'] . ' — ' . ($order['table_number']
                        ? 'table ' . $order['table_number']
                        : 'room service'),
                    (float) $order['total'],
                    $userId,
                    'FB-' . $order['order_number']
                );
            }

            DB::update('fb_orders', [
                'status'         => 'PAID',
                'settled_method' => $method,
                'folio_id'       => $folioId,
            ], 'id = :where_id', ['where_id' => $orderId]);

            AuditLog::record($userId, 'FB_ORDER_SETTLED', 'fb_order', $orderId, null, [
                'method' => $method,
                'total'  => $order['total'],
            ]);

            return $this->detail($orderId);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $orderId): array
    {
        $order = DB::selectOne(
            'SELECT o.*, ol.name AS outlet_name, r.room_number,
                    u.full_name AS server_name
               FROM fb_orders o
               JOIN fb_outlets ol ON ol.id = o.outlet_id
               LEFT JOIN rooms r   ON r.id = o.room_id
               LEFT JOIN users u   ON u.id = o.server_id
              WHERE o.id = ?',
            [$orderId]
        );

        if ($order === null) {
            throw HttpException::notFound('Order ' . $orderId);
        }

        $order['items'] = DB::select(
            'SELECT * FROM fb_order_items WHERE order_id = ? ORDER BY id',
            [$orderId]
        );

        $order['tickets'] = DB::select(
            'SELECT t.*, s.name AS station_name
               FROM kds_tickets t
               JOIN kds_stations s ON s.id = t.station_id
              WHERE t.fb_order_id = ?',
            [$orderId]
        );

        return $order;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listing(?string $status, ?int $outletId): array
    {
        $where    = [];
        $bindings = [];

        if ($status !== null && $status !== '') {
            $where[]    = 'o.status = ?';
            $bindings[] = $status;
        }

        if ($outletId !== null) {
            $where[]    = 'o.outlet_id = ?';
            $bindings[] = $outletId;
        }

        $clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        return DB::select(
            'SELECT o.*, ol.name AS outlet_name, r.room_number,
                    (SELECT COUNT(*) FROM fb_order_items i
                      WHERE i.order_id = o.id AND i.status <> "VOIDED") AS item_count
               FROM fb_orders o
               JOIN fb_outlets ol ON ol.id = o.outlet_id
               LEFT JOIN rooms r   ON r.id = o.room_id'
            . $clause
            . ' ORDER BY o.created_at DESC LIMIT 200',
            $bindings
        );
    }

    private function nextOrderNumber(): string
    {
        $prefix = SystemConfig::get('order_prefix', 'ORD') ?? 'ORD';

        $row = DB::selectOne(
            'SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(order_number, "-", -1) AS UNSIGNED)), 0) AS last
               FROM fb_orders WHERE order_number LIKE ?',
            [$prefix . '-%']
        );

        return sprintf('%s-%06d', $prefix, ((int) ($row['last'] ?? 0)) + 1);
    }
}
