<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;
use Stayio\Services\Accounting\LedgerService;

/**
 * Credit customers: the city ledger.
 *
 * Corporates, travel agents, NGOs and event clients who are invoiced rather than
 * settling at the desk. Distinct from `guests` — a guest is the person in the
 * room, a customer is the organisation that pays. The same stay routinely
 * involves both, which is why the POS ended up with its own pos_customers table
 * and why this now lives system-wide.
 *
 * The account is an append-only ledger for the same reason folios are: an
 * invoice that can be edited after it has been sent is not an invoice.
 */
final class CustomerService
{
    public function __construct(
        private readonly LedgerService $ledger = new LedgerService(),
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listing(?string $search = null, bool $includeInactive = false): array
    {
        $where    = $includeInactive ? [] : ['c.is_active = 1'];
        $bindings = [];

        if ($search !== null && $search !== '') {
            $where[]    = '(c.name LIKE ? OR c.code LIKE ? OR c.contact_person LIKE ?)';
            $term       = '%' . $search . '%';
            $bindings   = [$term, $term, $term];
        }

        $clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        return DB::select(
            "SELECT c.*,
                    rp.code AS rate_plan_code,
                    COALESCE(t.balance, 0)      AS balance,
                    COALESCE(t.overdue, 0)      AS overdue,
                    GREATEST(c.credit_limit - COALESCE(t.balance, 0), 0) AS credit_available
               FROM customers c
               LEFT JOIN rate_plans rp ON rp.id = c.rate_plan_id
               LEFT JOIN (
                   SELECT customer_id,
                          SUM(debit) - SUM(credit) AS balance,
                          SUM(CASE WHEN due_date IS NOT NULL AND due_date < CURDATE()
                                   THEN debit - credit ELSE 0 END) AS overdue
                     FROM customer_transactions
                    GROUP BY customer_id
               ) t ON t.customer_id = c.id
               {$clause}
              ORDER BY c.name",
            $bindings
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function save(array $data, ?int $customerId, int $userId): array
    {
        $values = [
            'name'               => $data['name'],
            'customer_type'      => $data['customer_type'] ?? 'CORPORATE',
            'contact_person'     => $data['contact_person'] ?? null,
            'email'              => $data['email'] ?? null,
            'phone'              => $data['phone'] ?? null,
            'address'            => $data['address'] ?? null,
            'kra_pin'            => $data['kra_pin'] ?? null,
            'credit_limit'       => (float) ($data['credit_limit'] ?? 0),
            'payment_terms_days' => (int) ($data['payment_terms_days'] ?? 30),
            'rate_plan_id'       => $data['rate_plan_id'] ?? null,
            'discount_percent'   => (float) ($data['discount_percent'] ?? 0),
            'notes'              => $data['notes'] ?? null,
        ];

        if (array_key_exists('is_active', $data)) {
            $values['is_active'] = $data['is_active'] ? 1 : 0;
        }

        if ($customerId === null) {
            $values['code']       = $this->nextCode();
            $values['created_by'] = $userId;

            $customerId = DB::insert('customers', $values);

            AuditLog::record($userId, 'CUSTOMER_CREATED', 'customer', $customerId, null, [
                'name'         => $values['name'],
                'credit_limit' => $values['credit_limit'],
            ]);
        } else {
            $existing = DB::selectOne('SELECT * FROM customers WHERE id = ?', [$customerId]);

            if ($existing === null) {
                throw HttpException::notFound('Customer ' . $customerId);
            }

            $assignments = [];
            $bindings    = [];

            foreach ($values as $column => $value) {
                $assignments[] = $column . ' = ?';
                $bindings[]    = $value;
            }

            $bindings[] = $customerId;

            DB::statement(
                'UPDATE customers SET ' . implode(', ', $assignments) . ' WHERE id = ?',
                $bindings
            );

            AuditLog::record($userId, 'CUSTOMER_UPDATED', 'customer', $customerId, [
                'credit_limit' => $existing['credit_limit'],
            ], ['credit_limit' => $values['credit_limit']]);
        }

        return $this->detail($customerId);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $customerId): array
    {
        $customer = DB::selectOne(
            'SELECT c.*, rp.code AS rate_plan_code, rp.name AS rate_plan_name
               FROM customers c
               LEFT JOIN rate_plans rp ON rp.id = c.rate_plan_id
              WHERE c.id = ?',
            [$customerId]
        );

        if ($customer === null) {
            throw HttpException::notFound('Customer ' . $customerId);
        }

        $customer['transactions'] = $this->statement($customerId);
        $customer['balance']      = $this->balance($customerId);

        return $customer;
    }

    /**
     * The account statement, with a running balance.
     *
     * @return array<int, array<string, mixed>>
     */
    public function statement(int $customerId): array
    {
        $rows = DB::select(
            'SELECT t.*, u.full_name AS posted_by_name, j.journal_number,
                    CASE WHEN t.due_date IS NOT NULL AND t.due_date < CURDATE()
                              AND t.debit > 0
                         THEN DATEDIFF(CURDATE(), t.due_date) ELSE 0 END AS days_overdue
               FROM customer_transactions t
               LEFT JOIN users u        ON u.id = t.posted_by
               LEFT JOIN gl_journals j  ON j.id = t.journal_id
              WHERE t.customer_id = ?
              ORDER BY t.tx_date, t.id',
            [$customerId]
        );

        $running = 0.0;

        foreach ($rows as &$row) {
            $running += (float) $row['debit'] - (float) $row['credit'];
            $row['running_balance'] = round($running, 2);
        }
        unset($row);

        return $rows;
    }

    public function balance(int $customerId): float
    {
        $row = DB::selectOne(
            'SELECT COALESCE(SUM(debit) - SUM(credit), 0) AS balance
               FROM customer_transactions WHERE customer_id = ?',
            [$customerId]
        );

        return round((float) ($row['balance'] ?? 0), 2);
    }

    /**
     * Raise an invoice, optionally transferring a guest folio onto the account.
     *
     * This is how a corporate stay is billed: the guest checks out with a zero
     * folio because the balance moves to the company's account, and the company
     * is invoiced on terms.
     *
     * @return array<string, mixed>
     */
    public function invoice(int $customerId, array $data, int $userId): array
    {
        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0) {
            throw new HttpException('An invoice must be greater than zero.', 422);
        }

        return DB::transaction(function () use ($customerId, $data, $amount, $userId): array {
            $customer = DB::selectOne(
                'SELECT * FROM customers WHERE id = ? FOR UPDATE',
                [$customerId]
            );

            if ($customer === null) {
                throw HttpException::notFound('Customer ' . $customerId);
            }

            if (!$customer['is_active']) {
                throw HttpException::conflict('That account is closed.');
            }

            $balance = $this->balance($customerId);

            // The credit check. A zero limit means cash-only, so any charge is
            // refused rather than quietly extending credit nobody approved.
            if ($balance + $amount > (float) $customer['credit_limit'] + 0.01) {
                throw HttpException::conflict(sprintf(
                    'This would take %s to %s %s against a limit of %s %s. Raise the limit or take payment.',
                    $customer['name'],
                    SystemConfig::currency(),
                    number_format($balance + $amount, 2),
                    SystemConfig::currency(),
                    number_format((float) $customer['credit_limit'], 2)
                ));
            }

            $businessDate = SystemConfig::businessDate();
            $dueDate = date(
                'Y-m-d',
                strtotime($businessDate . ' +' . (int) $customer['payment_terms_days'] . ' days')
            );

            $reference = $data['reference'] ?? ('INV-' . $customer['code'] . '-' . date('YmdHis'));

            // Receivable moves from the guest ledger to the city ledger: the
            // property is still owed the money, just by someone else now.
            $journal = $this->ledger->post([
                [
                    'account' => 'CITY_LEDGER',
                    'debit'   => $amount,
                    'memo'    => $customer['name'] . ' — ' . $reference,
                ],
                [
                    'account' => !empty($data['folio_id']) ? 'GUEST_LEDGER' : 'REV_OTHER',
                    'credit'  => $amount,
                    'memo'    => !empty($data['folio_id'])
                        ? 'Folio transferred to city ledger'
                        : ($data['description'] ?? 'Invoiced to account'),
                ],
            ], [
                'journal_date' => $businessDate,
                'source'       => 'FOLIO',
                'source_type'  => 'customer_invoice',
                'source_id'    => $customerId,
                'source_ref'   => 'GL-INV-' . $reference,
                'memo'         => 'Invoice ' . $reference,
            ], $userId);

            $txId = DB::insert('customer_transactions', [
                'customer_id' => $customerId,
                'tx_date'     => $businessDate,
                'tx_type'     => 'INVOICE',
                'reference'   => $reference,
                'description' => $data['description'] ?? 'Invoice',
                'debit'       => $amount,
                'credit'      => 0,
                'due_date'    => $dueDate,
                'folio_id'    => $data['folio_id'] ?? null,
                'event_id'    => $data['event_id'] ?? null,
                'journal_id'  => $journal['id'] ?? null,
                'posted_by'   => $userId,
            ]);

            // If this settles a folio, credit it so the guest can check out at
            // zero rather than being asked for money their employer owes.
            if (!empty($data['folio_id'])) {
                DB::insert('folio_transactions', [
                    'folio_id'        => (int) $data['folio_id'],
                    'tx_date'         => date('Y-m-d H:i:s'),
                    'department_code' => 'PAYMENT',
                    'description'     => 'Transferred to ' . $customer['name'] . ' (' . $reference . ')',
                    'debit'           => 0,
                    'credit'          => $amount,
                    'reference'       => $reference,
                    'posted_by'       => $userId,
                ]);

                DB::update('folios', ['customer_id' => $customerId],
                    'id = :where_id', ['where_id' => (int) $data['folio_id']]);
            }

            AuditLog::record($userId, 'CUSTOMER_INVOICED', 'customer', $customerId, null, [
                'amount'    => $amount,
                'reference' => $reference,
            ]);

            return $this->detail($customerId) + ['transaction_id' => $txId];
        });
    }

    /**
     * Receive a payment against the account.
     */
    public function receivePayment(int $customerId, array $data, int $userId): array
    {
        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0) {
            throw new HttpException('A payment must be greater than zero.', 422);
        }

        return DB::transaction(function () use ($customerId, $data, $amount, $userId): array {
            $customer = DB::selectOne('SELECT * FROM customers WHERE id = ?', [$customerId]);

            if ($customer === null) {
                throw HttpException::notFound('Customer ' . $customerId);
            }

            $method = (string) ($data['method'] ?? 'BANK_TRANSFER');

            $cashAccount = match ($method) {
                'CASH'         => 'CASH',
                'MOBILE_MONEY' => 'MOBILE_MONEY',
                'CARD'         => 'CARD',
                default        => 'BANK',
            };

            $businessDate = SystemConfig::businessDate();
            $reference    = $data['reference'] ?? ('RCT-' . date('YmdHis'));

            $journal = $this->ledger->post([
                [
                    'account' => $cashAccount,
                    'debit'   => $amount,
                    'memo'    => $customer['name'] . ' payment ' . $reference,
                ],
                [
                    'account' => 'CITY_LEDGER',
                    'credit'  => $amount,
                    'memo'    => 'Settled by ' . $customer['name'],
                ],
            ], [
                'journal_date' => $businessDate,
                'source'       => 'PAYMENT',
                'source_type'  => 'customer_payment',
                'source_id'    => $customerId,
                'source_ref'   => 'GL-RCT-' . $reference,
                'memo'         => 'Payment from ' . $customer['name'],
            ], $userId);

            DB::insert('customer_transactions', [
                'customer_id' => $customerId,
                'tx_date'     => $businessDate,
                'tx_type'     => 'PAYMENT',
                'reference'   => $reference,
                'description' => 'Payment received — ' . str_replace('_', ' ', $method),
                'debit'       => 0,
                'credit'      => $amount,
                'journal_id'  => $journal['id'] ?? null,
                'posted_by'   => $userId,
            ]);

            AuditLog::record($userId, 'CUSTOMER_PAYMENT', 'customer', $customerId, null, [
                'amount' => $amount,
                'method' => $method,
            ]);

            return $this->detail($customerId);
        });
    }

    /**
     * Aged receivables — the collections list.
     *
     * @return array<string, mixed>
     */
    public function aging(): array
    {
        $rows = DB::select(
            "SELECT c.id, c.code, c.name, c.customer_type, c.payment_terms_days,
                    ROUND(SUM(t.debit - t.credit), 2) AS balance,
                    ROUND(SUM(CASE WHEN t.due_date IS NULL OR t.due_date >= CURDATE()
                                   THEN t.debit - t.credit ELSE 0 END), 2) AS current_due,
                    ROUND(SUM(CASE WHEN t.due_date < CURDATE()
                                    AND t.due_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                                   THEN t.debit - t.credit ELSE 0 END), 2) AS days_1_30,
                    ROUND(SUM(CASE WHEN t.due_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                                    AND t.due_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
                                   THEN t.debit - t.credit ELSE 0 END), 2) AS days_31_60,
                    ROUND(SUM(CASE WHEN t.due_date < DATE_SUB(CURDATE(), INTERVAL 60 DAY)
                                   THEN t.debit - t.credit ELSE 0 END), 2) AS days_60_plus
               FROM customers c
               JOIN customer_transactions t ON t.customer_id = c.id
              GROUP BY c.id, c.code, c.name, c.customer_type, c.payment_terms_days
             HAVING balance <> 0
              ORDER BY days_60_plus DESC, balance DESC"
        );

        $totals = ['balance' => 0.0, 'current_due' => 0.0, 'days_1_30' => 0.0,
                   'days_31_60' => 0.0, 'days_60_plus' => 0.0];

        foreach ($rows as $row) {
            foreach ($totals as $key => $value) {
                $totals[$key] = round($value + (float) $row[$key], 2);
            }
        }

        return ['customers' => $rows, 'totals' => $totals];
    }

    private function nextCode(): string
    {
        $row = DB::selectOne(
            'SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(code, "-", -1) AS UNSIGNED)), 0) AS last
               FROM customers WHERE code LIKE "CUS-%"'
        );

        return sprintf('CUS-%05d', ((int) ($row['last'] ?? 0)) + 1);
    }
}
