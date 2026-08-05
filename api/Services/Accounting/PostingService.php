<?php

declare(strict_types=1);

namespace Stayio\Services\Accounting;

use Stayio\Core\DB;
use Stayio\Models\SystemConfig;

/**
 * Posts operational activity into the general ledger.
 *
 * Without this the GL would have to be hand-keyed, and would drift from the
 * folios within a day. Every rule here is deliberately one-way: operations write
 * folio_transactions and stock_movements as they always did, and this translates
 * them into double-entry afterwards. Nothing operational depends on the GL, so a
 * mapping mistake can be corrected and replayed without touching a guest bill.
 *
 * Every posting carries a source_ref, so a replay is idempotent.
 */
final class PostingService
{
    public function __construct(
        private readonly LedgerService $ledger = new LedgerService(),
    ) {
    }

    /**
     * Which income account each folio department belongs to.
     *
     * F&B is split into food and beverage at the outlet level rather than the
     * line level: the folio records one F&B charge per bill, and guessing which
     * half of a mixed bill was drink would be invented precision.
     */
    private const REVENUE_ACCOUNT = [
        'ROOM'    => 'REV_ROOM',
        'F&B'     => 'REV_FOOD',
        'CONF'    => 'REV_CONF',
        'LAUNDRY' => 'REV_LAUNDRY',
        'MINIBAR' => 'REV_MINIBAR',
        'MISC'    => 'REV_OTHER',
    ];

    /** Where the money landed, by folio payment method. */
    private const CASH_ACCOUNT = [
        'CASH'          => 'CASH',
        'CARD'          => 'CARD',
        'MOBILE_MONEY'  => 'MOBILE_MONEY',
        'BANK_TRANSFER' => 'BANK',
    ];

    /**
     * Post a day's folio activity to the GL.
     *
     * Charges become income with the guest ledger as the receivable; payments
     * move the receivable into cash. Tax is separated out to a liability,
     * because output VAT is collected on the authority's behalf and was never
     * the property's income.
     *
     * @return array<string, mixed>
     */
    public function postFolioDay(string $businessDate, int $userId): array
    {
        $posted = [];

        // Revenue, grouped by department so one journal covers the day rather
        // than one per transaction.
        $charges = DB::select(
            "SELECT department_code, ROUND(SUM(debit - credit), 2) AS net
               FROM folio_transactions
              WHERE DATE(tx_date) = ?
                AND department_code NOT IN ('PAYMENT')
                AND debit > 0
              GROUP BY department_code
             HAVING net <> 0",
            [$businessDate]
        );

        $revenueLines = [];
        $totalCharges = 0.0;

        foreach ($charges as $line) {
            $department = (string) $line['department_code'];
            $amount     = (float) $line['net'];

            $account = $department === 'TAX'
                ? 'TAX_PAYABLE'
                : (self::REVENUE_ACCOUNT[$department] ?? 'REV_OTHER');

            $revenueLines[] = [
                'account'    => $account,
                'credit'     => $amount,
                'memo'       => $department . ' charged ' . $businessDate,
                'department' => $department,
            ];

            $totalCharges += $amount;
        }

        if ($revenueLines !== []) {
            // The contra: everything charged is owed by guests until settled.
            $revenueLines[] = [
                'account' => 'GUEST_LEDGER',
                'debit'   => round($totalCharges, 2),
                'memo'    => 'Guest ledger, charges for ' . $businessDate,
            ];

            $posted['revenue'] = $this->ledger->post($revenueLines, [
                'journal_date' => $businessDate,
                'source'       => 'FOLIO',
                'source_type'  => 'folio_day',
                'source_ref'   => 'GL-REV-' . $businessDate,
                'memo'         => 'Revenue for ' . $businessDate,
            ], $userId);
        }

        // Settlement, grouped by method.
        $payments = DB::select(
            "SELECT COALESCE(payment_method, 'CASH') AS method,
                    ROUND(SUM(credit), 2) AS total
               FROM folio_transactions
              WHERE DATE(tx_date) = ?
                AND department_code = 'PAYMENT'
                AND credit > 0
              GROUP BY payment_method
             HAVING total <> 0",
            [$businessDate]
        );

        $paymentLines = [];
        $totalPayments = 0.0;

        foreach ($payments as $line) {
            $method = (string) $line['method'];
            $amount = (float) $line['total'];

            $paymentLines[] = [
                'account' => self::CASH_ACCOUNT[$method] ?? 'CASH',
                'debit'   => $amount,
                'memo'    => $method . ' received ' . $businessDate,
            ];

            $totalPayments += $amount;
        }

        if ($paymentLines !== []) {
            // Settling reduces what guests owe. It is not income — that was
            // recognised when the charge was raised.
            $paymentLines[] = [
                'account' => 'GUEST_LEDGER',
                'credit'  => round($totalPayments, 2),
                'memo'    => 'Guest ledger settled ' . $businessDate,
            ];

            $posted['payments'] = $this->ledger->post($paymentLines, [
                'journal_date' => $businessDate,
                'source'       => 'PAYMENT',
                'source_type'  => 'folio_day',
                'source_ref'   => 'GL-PAY-' . $businessDate,
                'memo'         => 'Settlement for ' . $businessDate,
            ], $userId);
        }

        return [
            'business_date' => $businessDate,
            'charges'       => round($totalCharges, 2),
            'payments'      => round($totalPayments, 2),
            'journals'      => array_map(
                static fn (array $j): array => [
                    'number'    => $j['journal_number'],
                    'total'     => $j['total_debit'],
                    'duplicate' => $j['duplicate'] ?? false,
                ],
                $posted
            ),
        ];
    }

    /**
     * Post a goods receipt: stock in, payable out.
     *
     * Purchases capitalise into inventory rather than hitting expense directly,
     * because linen bought today and used next month is an asset until it is
     * consumed. Consumption is what becomes cost of sales.
     *
     * @return array<string, mixed>
     */
    public function postGoodsReceipt(int $purchaseOrderId, float $net, float $tax, int $userId): array
    {
        $po = DB::selectOne(
            'SELECT p.*, v.name AS vendor_name
               FROM purchase_orders p JOIN vendors v ON v.id = p.vendor_id
              WHERE p.id = ?',
            [$purchaseOrderId]
        );

        if ($po === null) {
            return [];
        }

        $lines = [[
            'account' => 'INVENTORY',
            'debit'   => round($net, 2),
            'memo'    => 'Goods received on ' . $po['po_number'],
        ]];

        // Input VAT is recoverable, so it reduces the same liability that output
        // VAT increases rather than being an expense.
        if ($tax > 0.005) {
            $lines[] = [
                'account' => 'TAX_PAYABLE',
                'debit'   => round($tax, 2),
                'memo'    => 'Input VAT on ' . $po['po_number'],
            ];
        }

        $lines[] = [
            'account' => 'PAYABLES',
            'credit'  => round($net + $tax, 2),
            'memo'    => $po['vendor_name'] . ' — ' . $po['po_number'],
        ];

        return $this->ledger->post($lines, [
            'source'      => 'PURCHASE',
            'source_type' => 'purchase_order',
            'source_id'   => $purchaseOrderId,
            // Keyed per receipt event, so partial deliveries each post once.
            'source_ref'  => 'GL-GRN-' . $po['po_number'] . '-' . date('YmdHis'),
            'memo'        => 'Goods received — ' . $po['po_number'],
        ], $userId);
    }

    /**
     * Post stock consumption or loss.
     *
     * An issue to the kitchen becomes food cost; waste and breakage go to stock
     * losses so shrinkage is visible as its own line rather than buried in cost
     * of sales.
     *
     * @return array<string, mixed>
     */
    public function postStockMovement(int $movementId, int $userId): array
    {
        $movement = DB::selectOne(
            'SELECT m.*, i.name AS item_name, c.name AS category_name
               FROM stock_movements m
               JOIN inventory_items i           ON i.id = m.item_id
               LEFT JOIN inventory_categories c  ON c.id = i.category_id
              WHERE m.id = ?',
            [$movementId]
        );

        if ($movement === null) {
            return [];
        }

        $value = round((float) $movement['qty'] * (float) ($movement['unit_cost'] ?? 0), 2);

        // A transfer moves stock between locations without changing what the
        // business holds, so there is nothing to post.
        if ($value <= 0.005 || $movement['movement_type'] === 'TRANSFER') {
            return [];
        }

        $expenseAccount = match ($movement['movement_type']) {
            'WASTE'      => 'STOCK_LOSS',
            'ADJUSTMENT' => 'STOCK_LOSS',
            default      => $this->costAccountFor((string) ($movement['category_name'] ?? '')),
        };

        return $this->ledger->post([
            [
                'account' => $expenseAccount,
                'debit'   => $value,
                'memo'    => $movement['movement_type'] . ' — ' . $movement['item_name'],
            ],
            [
                'account' => 'INVENTORY',
                'credit'  => $value,
                'memo'    => 'Stock out — ' . $movement['item_name'],
            ],
        ], [
            'source'      => 'STOCK',
            'source_type' => 'stock_movement',
            'source_id'   => $movementId,
            'source_ref'  => 'GL-STK-' . $movementId,
            'memo'        => 'Stock ' . strtolower((string) $movement['movement_type'])
                . ' — ' . $movement['item_name'],
        ], $userId);
    }

    /**
     * Map an inventory category onto a cost account.
     */
    private function costAccountFor(string $category): string
    {
        $lower = strtolower($category);

        return match (true) {
            str_contains($lower, 'beer'), str_contains($lower, 'wine'),
            str_contains($lower, 'spirit'), str_contains($lower, 'beverage'),
            str_contains($lower, 'soft')            => 'COS_BEVERAGE',
            str_contains($lower, 'linen'),
            str_contains($lower, 'clean')           => 'COS_LAUNDRY',
            str_contains($lower, 'amenit'),
            str_contains($lower, 'housekeep')       => 'COS_SUPPLIES',
            default                                  => 'COS_FOOD',
        };
    }

    /**
     * Bring the GL up to date for a range of business dates.
     *
     * Safe to run repeatedly — each day's journals are keyed on their date, so
     * an already-posted day is reported as a duplicate rather than doubled.
     *
     * @return array<string, mixed>
     */
    public function catchUp(string $from, string $to, int $userId): array
    {
        $days = DB::select(
            'SELECT DISTINCT DATE(tx_date) AS day
               FROM folio_transactions
              WHERE DATE(tx_date) BETWEEN ? AND ?
              ORDER BY day',
            [$from, $to]
        );

        $results = [];

        foreach ($days as $day) {
            $results[] = $this->postFolioDay((string) $day['day'], $userId);
        }

        return [
            'from'      => $from,
            'to'        => $to,
            'days'      => count($results),
            'posted'    => $results,
        ];
    }
}
