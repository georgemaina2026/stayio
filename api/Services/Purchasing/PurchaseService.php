<?php

declare(strict_types=1);

namespace Stayio\Services\Purchasing;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;
use Stayio\Services\Accounting\PostingService;

/**
 * Purchasing and goods receiving, property-wide.
 *
 * Moved out of the POS, where it only covered bar and restaurant stock. A hotel
 * buys linen, amenities, cleaning supplies and maintenance parts too, and none
 * of that belongs to a till.
 *
 * Receiving does three things in one transaction: records the delivered
 * quantity, moves the stock, and posts the payable to the ledger. Doing any one
 * without the others leaves the books, the stock count and the supplier's
 * statement disagreeing.
 */
final class PurchaseService
{
    public function __construct(
        private readonly PostingService $posting = new PostingService(),
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<int, array{item_id:int, qty_ordered:float, unit_price:float}> $lines
     * @return array<string, mixed>
     */
    public function create(array $data, array $lines, int $userId): array
    {
        if ($lines === []) {
            throw new HttpException('A purchase order needs at least one line.', 422);
        }

        return DB::transaction(function () use ($data, $lines, $userId): array {
            $vendorId = (int) $data['vendor_id'];

            if (DB::selectOne('SELECT id FROM vendors WHERE id = ?', [$vendorId]) === null) {
                throw HttpException::notFound('Vendor ' . $vendorId);
            }

            $poId = DB::insert('purchase_orders', [
                'po_number'         => $this->nextNumber(),
                'vendor_id'         => $vendorId,
                'location_id'       => $data['location_id'] ?? null,
                'status'            => 'DRAFT',
                'expected_delivery' => $data['expected_delivery'] ?? null,
                'notes'             => $data['notes'] ?? null,
                'created_by'        => $userId,
            ]);

            foreach ($lines as $line) {
                $itemId = (int) $line['item_id'];

                if (DB::selectOne('SELECT id FROM inventory_items WHERE id = ?', [$itemId]) === null) {
                    throw HttpException::notFound('Inventory item ' . $itemId);
                }

                $qty  = (float) $line['qty_ordered'];
                $unit = (float) $line['unit_price'];

                if ($qty <= 0) {
                    throw new HttpException('Every line needs a quantity greater than zero.', 422);
                }

                DB::insert('purchase_order_items', [
                    'po_id'       => $poId,
                    'item_id'     => $itemId,
                    'qty_ordered' => $qty,
                    'unit_price'  => $unit,
                    'line_total'  => round($qty * $unit, 2),
                ]);
            }

            $this->recalculate($poId);

            AuditLog::record($userId, 'PO_CREATED', 'purchase_order', $poId);

            return $this->detail($poId);
        });
    }

    /**
     * Totals are always recomputed from the lines, never taken from the client.
     */
    public function recalculate(int $poId): void
    {
        $row = DB::selectOne(
            'SELECT COALESCE(SUM(qty_ordered * unit_price), 0) AS net
               FROM purchase_order_items WHERE po_id = ?',
            [$poId]
        );

        $net = round((float) ($row['net'] ?? 0), 2);
        $tax = round($net * SystemConfig::taxRate() / 100, 2);

        DB::update('purchase_orders', [
            'subtotal'  => $net,
            'tax_total' => $tax,
            'total'     => round($net + $tax, 2),
        ], 'id = :where_id', ['where_id' => $poId]);
    }

    /**
     * Send a draft order to the supplier.
     */
    public function send(int $poId, int $userId): array
    {
        $po = DB::selectOne('SELECT * FROM purchase_orders WHERE id = ?', [$poId]);

        if ($po === null) {
            throw HttpException::notFound('Purchase order ' . $poId);
        }

        if ($po['status'] !== 'DRAFT') {
            throw HttpException::conflict('Only a draft order can be sent.');
        }

        DB::update('purchase_orders', ['status' => 'SENT'], 'id = :where_id', ['where_id' => $poId]);

        AuditLog::record($userId, 'PO_SENT', 'purchase_order', $poId);

        return $this->detail($poId);
    }

    /**
     * Receive a delivery.
     *
     * Partial deliveries are normal, so each receipt records only what arrived
     * and the order stays PARTIAL until the full quantity is in. Over-receiving
     * is refused: a supplier sending more than was ordered is a conversation,
     * not a silent stock increase.
     *
     * @param array<int, array{po_item_id:int, qty:float}> $received
     * @return array<string, mixed>
     */
    public function receive(int $poId, array $received, int $userId): array
    {
        if ($received === []) {
            throw new HttpException('Record at least one received line.', 422);
        }

        return DB::transaction(function () use ($poId, $received, $userId): array {
            $po = DB::selectOne('SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE', [$poId]);

            if ($po === null) {
                throw HttpException::notFound('Purchase order ' . $poId);
            }

            if (in_array($po['status'], ['DRAFT', 'CLOSED', 'CANCELLED'], true)) {
                throw HttpException::conflict(
                    'A ' . strtolower((string) $po['status']) . ' order cannot receive stock.'
                );
            }

            $locationId = $po['location_id'] !== null
                ? (int) $po['location_id']
                : $this->defaultStore();

            $netReceived = 0.0;

            foreach ($received as $line) {
                $poItem = DB::selectOne(
                    'SELECT pi.*, i.name AS item_name
                       FROM purchase_order_items pi
                       JOIN inventory_items i ON i.id = pi.item_id
                      WHERE pi.id = ? AND pi.po_id = ? FOR UPDATE',
                    [(int) $line['po_item_id'], $poId]
                );

                if ($poItem === null) {
                    throw HttpException::notFound('Order line ' . $line['po_item_id']);
                }

                $qty = (float) $line['qty'];

                if ($qty <= 0) {
                    continue;
                }

                $outstanding = (float) $poItem['qty_ordered'] - (float) $poItem['qty_received'];

                if ($qty > $outstanding + 0.0001) {
                    throw HttpException::conflict(sprintf(
                        'Only %s of %s is still outstanding; %s was entered.',
                        rtrim(rtrim(number_format($outstanding, 2), '0'), '.'),
                        $poItem['item_name'],
                        rtrim(rtrim(number_format($qty, 2), '0'), '.')
                    ));
                }

                DB::statement(
                    'UPDATE purchase_order_items SET qty_received = qty_received + ? WHERE id = ?',
                    [$qty, (int) $poItem['id']]
                );

                // Stock in, at the ordered price so the weighted average uses
                // what was actually paid.
                DB::statement(
                    'INSERT INTO stock_levels (item_id, location_id, qty_on_hand)
                     VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE qty_on_hand = qty_on_hand + VALUES(qty_on_hand)',
                    [(int) $poItem['item_id'], $locationId, $qty]
                );

                DB::insert('stock_movements', [
                    'item_id'        => (int) $poItem['item_id'],
                    'to_location_id' => $locationId,
                    'movement_type'  => 'RECEIPT',
                    'qty'            => $qty,
                    'unit_cost'      => (float) $poItem['unit_price'],
                    'reference_type' => 'PO',
                    'reference_id'   => $poId,
                    'notes'          => 'Received on ' . $po['po_number'],
                    'created_by'     => $userId,
                ]);

                $this->rollAverageCost(
                    (int) $poItem['item_id'],
                    $qty,
                    (float) $poItem['unit_price']
                );

                $netReceived += $qty * (float) $poItem['unit_price'];
            }

            // Fully received when nothing is outstanding on any line.
            $outstanding = DB::selectOne(
                'SELECT COUNT(*) AS remaining FROM purchase_order_items
                  WHERE po_id = ? AND qty_received < qty_ordered',
                [$poId]
            );

            DB::update('purchase_orders', [
                'status' => (int) ($outstanding['remaining'] ?? 0) === 0 ? 'RECEIVED' : 'PARTIAL',
            ], 'id = :where_id', ['where_id' => $poId]);

            $tax = round($netReceived * SystemConfig::taxRate() / 100, 2);

            // The ledger side: stock capitalised, supplier owed.
            $journal = $this->posting->postGoodsReceipt($poId, $netReceived, $tax, $userId);

            AuditLog::record($userId, 'PO_RECEIVED', 'purchase_order', $poId, null, [
                'net'     => round($netReceived, 2),
                'journal' => $journal['journal_number'] ?? null,
            ]);

            return $this->detail($poId) + ['journal' => $journal];
        });
    }

    /**
     * Weighted average rather than latest cost, so the holding is not restated
     * every time a price moves.
     */
    private function rollAverageCost(int $itemId, float $qty, float $unitCost): void
    {
        $onHand = DB::selectOne(
            'SELECT COALESCE(SUM(qty_on_hand), 0) AS total FROM stock_levels WHERE item_id = ?',
            [$itemId]
        );

        $total = (float) ($onHand['total'] ?? 0);

        if ($total <= 0) {
            return;
        }

        $item  = DB::selectOne('SELECT avg_cost FROM inventory_items WHERE id = ?', [$itemId]);
        $prior = max(0.0, $total - $qty);

        DB::statement(
            'UPDATE inventory_items SET avg_cost = ? WHERE id = ?',
            [
                round((($prior * (float) ($item['avg_cost'] ?? 0)) + ($qty * $unitCost)) / $total, 4),
                $itemId,
            ]
        );
    }

    private function defaultStore(): int
    {
        $row = DB::selectOne(
            "SELECT id FROM inventory_locations WHERE location_type = 'STORE' ORDER BY id LIMIT 1"
        );

        if ($row === null) {
            throw new HttpException('No receiving store is configured.', 422);
        }

        return (int) $row['id'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listing(?string $status = null): array
    {
        $where    = '';
        $bindings = [];

        if ($status !== null && $status !== '') {
            $where      = ' WHERE p.status = ?';
            $bindings[] = $status;
        }

        return DB::select(
            'SELECT p.*, v.name AS vendor_name, l.name AS location_name,
                    u.full_name AS created_by_name,
                    (SELECT COUNT(*) FROM purchase_order_items pi WHERE pi.po_id = p.id) AS line_count,
                    (SELECT COUNT(*) FROM purchase_order_items pi
                      WHERE pi.po_id = p.id AND pi.qty_received < pi.qty_ordered) AS outstanding_lines
               FROM purchase_orders p
               JOIN vendors v ON v.id = p.vendor_id
               LEFT JOIN inventory_locations l ON l.id = p.location_id
               LEFT JOIN users u ON u.id = p.created_by'
            . $where
            . ' ORDER BY p.id DESC LIMIT 300',
            $bindings
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $poId): array
    {
        $po = DB::selectOne(
            'SELECT p.*, v.name AS vendor_name, v.contact_person, v.phone AS vendor_phone,
                    v.payment_terms, l.name AS location_name, u.full_name AS created_by_name
               FROM purchase_orders p
               JOIN vendors v ON v.id = p.vendor_id
               LEFT JOIN inventory_locations l ON l.id = p.location_id
               LEFT JOIN users u ON u.id = p.created_by
              WHERE p.id = ?',
            [$poId]
        );

        if ($po === null) {
            throw HttpException::notFound('Purchase order ' . $poId);
        }

        $po['items'] = DB::select(
            'SELECT pi.*, i.name AS item_name, i.sku, i.uom_purchase,
                    (pi.qty_ordered - pi.qty_received) AS qty_outstanding
               FROM purchase_order_items pi
               JOIN inventory_items i ON i.id = pi.item_id
              WHERE pi.po_id = ? ORDER BY pi.id',
            [$poId]
        );

        return $po;
    }

    // -- Suppliers -----------------------------------------------------------

    /**
     * @return array<int, array<string, mixed>>
     */
    public function vendors(): array
    {
        return DB::select(
            "SELECT v.*,
                    (SELECT COUNT(*) FROM purchase_orders p WHERE p.vendor_id = v.id) AS order_count,
                    (SELECT COALESCE(SUM(p.total), 0) FROM purchase_orders p
                      WHERE p.vendor_id = v.id AND p.status IN ('RECEIVED','PARTIAL','CLOSED')) AS total_purchased,
                    (SELECT COALESCE(SUM(p.total), 0) FROM purchase_orders p
                      WHERE p.vendor_id = v.id AND p.status IN ('SENT','PARTIAL')) AS on_order
               FROM vendors v
              WHERE v.is_active = 1
              ORDER BY v.name"
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveVendor(array $data, ?int $vendorId, int $userId): array
    {
        $values = [
            'name'           => $data['name'],
            'contact_person' => $data['contact_person'] ?? null,
            'phone'          => $data['phone'] ?? null,
            'email'          => $data['email'] ?? null,
            'address'        => $data['address'] ?? null,
            'payment_terms'  => $data['payment_terms'] ?? null,
            'kra_pin'        => $data['kra_pin'] ?? null,
        ];

        if ($vendorId === null) {
            $vendorId = DB::insert('vendors', $values);
            AuditLog::record($userId, 'VENDOR_CREATED', 'vendor', $vendorId, null, $values);
        } else {
            $assignments = [];
            $bindings    = [];

            foreach ($values as $column => $value) {
                $assignments[] = $column . ' = ?';
                $bindings[]    = $value;
            }

            $bindings[] = $vendorId;

            DB::statement(
                'UPDATE vendors SET ' . implode(', ', $assignments) . ' WHERE id = ?',
                $bindings
            );

            AuditLog::record($userId, 'VENDOR_UPDATED', 'vendor', $vendorId, null, $values);
        }

        return DB::selectOne('SELECT * FROM vendors WHERE id = ?', [$vendorId]) ?? [];
    }

    private function nextNumber(): string
    {
        $row = DB::selectOne(
            'SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(po_number, "-", -1) AS UNSIGNED)), 0) AS last
               FROM purchase_orders WHERE po_number LIKE "PO-%"'
        );

        return sprintf('PO-%06d', ((int) ($row['last'] ?? 0)) + 1);
    }
}
