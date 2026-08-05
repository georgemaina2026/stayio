<?php

declare(strict_types=1);

namespace Stayio\Services\Inventory;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;

/**
 * Stock control across the property.
 *
 * Moved out of the POS and onto the Stayio schema so the hotel has one stock
 * ledger rather than two. The POS keeps selling against its own catalogue for
 * bar and restaurant items; what lives here is everything the property holds —
 * linen, amenities, cleaning supplies, minibar par and kitchen stores — which
 * housekeeping already writes to when it posts a minibar charge.
 *
 * stock_levels is a running total. stock_movements is the append-only record of
 * how it got there, and every change to a level goes through a movement so the
 * two can always be reconciled.
 */
final class StockService
{
    /** Movement types that add to the destination. */
    private const INBOUND = ['RECEIPT', 'RETURN'];

    /** Movement types that take from the source. */
    private const OUTBOUND = ['ISSUE', 'WASTE'];

    /**
     * Current stock, one row per item and location.
     *
     * @param array{location_id?: int, category_id?: int, low_only?: bool, search?: string} $filters
     * @return array<int, array<string, mixed>>
     */
    public function levels(array $filters = []): array
    {
        $where    = ['i.is_active = 1'];
        $bindings = [];

        if (!empty($filters['location_id'])) {
            $where[]    = 'sl.location_id = ?';
            $bindings[] = (int) $filters['location_id'];
        }

        if (!empty($filters['category_id'])) {
            $where[]    = 'i.category_id = ?';
            $bindings[] = (int) $filters['category_id'];
        }

        if (!empty($filters['search'])) {
            $where[]    = '(i.name LIKE ? OR i.sku LIKE ?)';
            $term       = '%' . $filters['search'] . '%';
            $bindings[] = $term;
            $bindings[] = $term;
        }

        // Compared against the item's reorder level, which is why this cannot
        // be an index on stock_levels — that table does not own the column.
        if (!empty($filters['low_only'])) {
            $where[] = 'COALESCE(sl.qty_on_hand, 0) <= i.reorder_level';
        }

        return DB::select(
            'SELECT sl.id, i.id AS item_id, i.sku, i.name, i.uom_consumption,
                    i.reorder_level, i.reorder_qty, i.avg_cost, i.sale_price,
                    c.name AS category_name,
                    l.id AS location_id, l.name AS location_name, l.location_type,
                    COALESCE(sl.qty_on_hand, 0)  AS qty_on_hand,
                    COALESCE(sl.qty_reserved, 0) AS qty_reserved,
                    COALESCE(sl.qty_on_hand, 0) - COALESCE(sl.qty_reserved, 0) AS qty_available,
                    ROUND(COALESCE(sl.qty_on_hand, 0) * i.avg_cost, 2) AS value_at_cost,
                    sl.last_counted,
                    CASE
                        WHEN COALESCE(sl.qty_on_hand, 0) <= 0 THEN 3
                        WHEN COALESCE(sl.qty_on_hand, 0) <= i.reorder_level THEN 2
                        ELSE 1
                    END AS stock_state
               FROM stock_levels sl
               JOIN inventory_items i          ON i.id = sl.item_id
               JOIN inventory_locations l      ON l.id = sl.location_id
               LEFT JOIN inventory_categories c ON c.id = i.category_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY stock_state DESC, i.name',
            $bindings
        );
    }

    /**
     * Totals for the header tiles.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $row = DB::selectOne(
            'SELECT
                 COUNT(DISTINCT i.id)                                    AS items,
                 ROUND(SUM(COALESCE(sl.qty_on_hand, 0) * i.avg_cost), 2) AS value_at_cost,
                 SUM(CASE WHEN COALESCE(sl.qty_on_hand,0) <= 0 THEN 1 ELSE 0 END)      AS out_of_stock,
                 SUM(CASE WHEN COALESCE(sl.qty_on_hand,0) > 0
                           AND COALESCE(sl.qty_on_hand,0) <= i.reorder_level
                          THEN 1 ELSE 0 END)                             AS low_stock
               FROM stock_levels sl
               JOIN inventory_items i ON i.id = sl.item_id
              WHERE i.is_active = 1'
        );

        return [
            'items'        => (int) ($row['items'] ?? 0),
            'value_at_cost' => round((float) ($row['value_at_cost'] ?? 0), 2),
            'out_of_stock' => (int) ($row['out_of_stock'] ?? 0),
            'low_stock'    => (int) ($row['low_stock'] ?? 0),
        ];
    }

    /**
     * Record a stock movement and apply it to the affected levels.
     *
     * Receipts also roll the weighted average cost, because valuing stock at
     * the latest purchase price overstates it whenever prices rise.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function move(array $data, int $userId): array
    {
        $type     = (string) $data['movement_type'];
        $itemId   = (int) $data['item_id'];
        $quantity = (float) $data['qty'];

        if ($quantity <= 0) {
            throw new HttpException('Quantity must be greater than zero.', 422);
        }

        $from = isset($data['from_location_id']) ? (int) $data['from_location_id'] : null;
        $to   = isset($data['to_location_id']) ? (int) $data['to_location_id'] : null;

        // Each type has a shape. Rejecting the wrong shape here beats writing a
        // movement that cannot be reconciled later.
        if (in_array($type, self::OUTBOUND, true) && $from === null) {
            throw new HttpException(ucfirst(strtolower($type)) . ' needs a source location.', 422);
        }

        if (in_array($type, self::INBOUND, true) && $to === null) {
            throw new HttpException(ucfirst(strtolower($type)) . ' needs a destination location.', 422);
        }

        if ($type === 'TRANSFER' && ($from === null || $to === null)) {
            throw new HttpException('A transfer needs both a source and a destination.', 422);
        }

        if ($type === 'TRANSFER' && $from === $to) {
            throw new HttpException('A transfer needs two different locations.', 422);
        }

        return DB::transaction(function () use (
            $type, $itemId, $quantity, $from, $to, $data, $userId
        ): array {
            $item = DB::selectOne(
                'SELECT * FROM inventory_items WHERE id = ? FOR UPDATE',
                [$itemId]
            );

            if ($item === null) {
                throw HttpException::notFound('Inventory item ' . $itemId);
            }

            if ($type === 'ADJUSTMENT') {
                // An adjustment sets the count to what was physically found, so
                // it needs a reason: an unexplained adjustment is
                // indistinguishable from shrinkage being hidden.
                if (empty($data['notes'])) {
                    throw new HttpException('An adjustment must record a reason.', 422);
                }

                $this->setLevel($to ?? $from, $itemId, $quantity);
            } else {
                if ($from !== null) {
                    $this->decrement($from, $itemId, $quantity, (string) $item['name']);
                }

                if ($to !== null) {
                    $this->increment($to, $itemId, $quantity);
                }
            }

            $unitCost = isset($data['unit_cost']) && $data['unit_cost'] !== ''
                ? (float) $data['unit_cost']
                : (float) $item['avg_cost'];

            $movementId = DB::insert('stock_movements', [
                'item_id'          => $itemId,
                'from_location_id' => $from,
                'to_location_id'   => $to,
                'movement_type'    => $type,
                'qty'              => $quantity,
                'unit_cost'        => $unitCost,
                'reference_type'   => $data['reference_type'] ?? 'MANUAL',
                'reference_id'     => $data['reference_id'] ?? null,
                'notes'            => $data['notes'] ?? null,
                'created_by'       => $userId,
            ]);

            if ($type === 'RECEIPT' && isset($data['unit_cost'])) {
                $this->rollAverageCost($itemId, $quantity, (float) $data['unit_cost']);
            }

            AuditLog::record($userId, 'STOCK_' . $type, 'inventory_item', $itemId, null, [
                'qty'   => $quantity,
                'from'  => $from,
                'to'    => $to,
                'notes' => $data['notes'] ?? null,
            ]);

            /*
             * Post the accounting effect.
             *
             * Stock leaving the building is when a purchase stops being an asset
             * and becomes a cost — an issue to the kitchen is food cost, waste is
             * a stock loss. Without this the ledger would show inventory growing
             * forever and no cost of sales at all.
             *
             * A transfer is skipped inside postStockMovement: moving stock
             * between two of the property's own locations changes nothing about
             * what the business holds.
             *
             * Deliberately not fatal. A misconfigured chart of accounts must not
             * stop a storekeeper issuing stock; the movement is recorded either
             * way and the ledger can be replayed.
             */
            try {
                (new \Stayio\Services\Accounting\PostingService())
                    ->postStockMovement($movementId, $userId);
            } catch (\Throwable $e) {
                error_log('[stayio] GL posting failed for stock movement '
                    . $movementId . ': ' . $e->getMessage());
            }

            return DB::selectOne(
                'SELECT m.*, i.name AS item_name, i.sku,
                        fl.name AS from_location, tl.name AS to_location,
                        u.full_name AS created_by_name
                   FROM stock_movements m
                   JOIN inventory_items i ON i.id = m.item_id
                   LEFT JOIN inventory_locations fl ON fl.id = m.from_location_id
                   LEFT JOIN inventory_locations tl ON tl.id = m.to_location_id
                   LEFT JOIN users u ON u.id = m.created_by
                  WHERE m.id = ?',
                [$movementId]
            ) ?? [];
        });
    }

    /**
     * Weighted average, not latest cost: valuing the whole holding at the most
     * recent purchase price overstates it every time prices rise.
     */
    private function rollAverageCost(int $itemId, float $quantity, float $unitCost): void
    {
        $onHand = DB::selectOne(
            'SELECT COALESCE(SUM(qty_on_hand), 0) AS total FROM stock_levels WHERE item_id = ?',
            [$itemId]
        );

        $total = (float) ($onHand['total'] ?? 0);
        $prior = max(0.0, $total - $quantity);

        if ($total <= 0) {
            return;
        }

        $item = DB::selectOne('SELECT avg_cost FROM inventory_items WHERE id = ?', [$itemId]);
        $priorCost = (float) ($item['avg_cost'] ?? 0);

        DB::statement(
            'UPDATE inventory_items SET avg_cost = ? WHERE id = ?',
            [round((($prior * $priorCost) + ($quantity * $unitCost)) / $total, 4), $itemId]
        );
    }

    private function decrement(int $locationId, int $itemId, float $quantity, string $itemName): void
    {
        $level = DB::selectOne(
            'SELECT qty_on_hand FROM stock_levels WHERE item_id = ? AND location_id = ? FOR UPDATE',
            [$itemId, $locationId]
        );

        $available = (float) ($level['qty_on_hand'] ?? 0);

        // Refusing beats a negative balance: stock that has gone missing is an
        // adjustment with a reason, not an issue.
        if ($available < $quantity) {
            $location = DB::selectOne('SELECT name FROM inventory_locations WHERE id = ?', [$locationId]);

            throw HttpException::conflict(sprintf(
                'Only %s of %s at %s. Record an adjustment if the count is wrong.',
                rtrim(rtrim(number_format($available, 2), '0'), '.'),
                $itemName,
                $location['name'] ?? ('location ' . $locationId)
            ));
        }

        DB::statement(
            'UPDATE stock_levels SET qty_on_hand = qty_on_hand - ?
              WHERE item_id = ? AND location_id = ?',
            [$quantity, $itemId, $locationId]
        );
    }

    private function increment(int $locationId, int $itemId, float $quantity): void
    {
        DB::statement(
            'INSERT INTO stock_levels (item_id, location_id, qty_on_hand)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE qty_on_hand = qty_on_hand + VALUES(qty_on_hand)',
            [$itemId, $locationId, $quantity]
        );
    }

    private function setLevel(?int $locationId, int $itemId, float $quantity): void
    {
        if ($locationId === null) {
            throw new HttpException('An adjustment needs a location.', 422);
        }

        DB::statement(
            'INSERT INTO stock_levels (item_id, location_id, qty_on_hand, last_counted)
             VALUES (?, ?, ?, CURDATE())
             ON DUPLICATE KEY UPDATE qty_on_hand = VALUES(qty_on_hand),
                                     last_counted = CURDATE()',
            [$itemId, $locationId, $quantity]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function movements(?int $itemId = null, int $limit = 200): array
    {
        $where    = '';
        $bindings = [];

        if ($itemId !== null) {
            $where      = ' WHERE m.item_id = ?';
            $bindings[] = $itemId;
        }

        return DB::select(
            'SELECT m.*, i.name AS item_name, i.sku, i.uom_consumption,
                    fl.name AS from_location, tl.name AS to_location,
                    u.full_name AS created_by_name
               FROM stock_movements m
               JOIN inventory_items i ON i.id = m.item_id
               LEFT JOIN inventory_locations fl ON fl.id = m.from_location_id
               LEFT JOIN inventory_locations tl ON tl.id = m.to_location_id
               LEFT JOIN users u ON u.id = m.created_by'
            . $where
            . ' ORDER BY m.id DESC LIMIT ' . max(1, min($limit, 500)),
            $bindings
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function items(): array
    {
        return DB::select(
            'SELECT i.*, c.name AS category_name,
                    COALESCE((SELECT SUM(qty_on_hand) FROM stock_levels sl
                               WHERE sl.item_id = i.id), 0) AS total_on_hand
               FROM inventory_items i
               LEFT JOIN inventory_categories c ON c.id = i.category_id
              WHERE i.is_active = 1
              ORDER BY i.name'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function locations(): array
    {
        return DB::select(
            'SELECT l.*, (SELECT COUNT(*) FROM stock_levels sl
                           WHERE sl.location_id = l.id AND sl.qty_on_hand > 0) AS lines_held
               FROM inventory_locations l
              WHERE l.is_active = 1
              ORDER BY l.location_type, l.name'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        return DB::select('SELECT * FROM inventory_categories ORDER BY name');
    }
}
