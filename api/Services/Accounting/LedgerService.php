<?php

declare(strict_types=1);

namespace Stayio\Services\Accounting;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;

/**
 * Double-entry general ledger.
 *
 * This answers a different question from the folio ledger. folio_transactions
 * records what a *guest* owes; the GL records what the *business* earned and
 * spent. A pallet of linen never touches a folio but is unmistakably an expense,
 * and a guest paying their bill is not income — it is a receivable turning into
 * cash. Deriving income and expense from folios alone gets both wrong.
 *
 * Every journal must balance. That cannot be enforced across rows in the schema,
 * so it is checked here before commit, and gl_trial_balance surfaces any
 * historical imbalance rather than hiding it.
 *
 * Journals are never edited or deleted. A mistake is corrected by a reversing
 * journal that points back at the original, for the same reason the folio ledger
 * works that way.
 */
final class LedgerService
{
    /**
     * Post a journal.
     *
     * @param array<int, array{account: int|string, debit?: float, credit?: float,
     *                         memo?: string, department?: string, outlet_id?: int}> $lines
     *        `account` accepts an id, a code, or a system_key.
     * @return array<string, mixed>
     */
    public function post(array $lines, array $data, int $userId): array
    {
        if (count($lines) < 2) {
            throw new HttpException('A journal needs at least two lines.', 422);
        }

        return DB::transaction(function () use ($lines, $data, $userId): array {
            $resolved = [];
            $debit    = 0.0;
            $credit   = 0.0;

            foreach ($lines as $index => $line) {
                $accountId = $this->resolveAccount($line['account']);

                $lineDebit  = round((float) ($line['debit'] ?? 0), 2);
                $lineCredit = round((float) ($line['credit'] ?? 0), 2);

                // A line is one or the other. Allowing both invites a "net"
                // line whose sign nobody can agree on later.
                if ($lineDebit > 0 && $lineCredit > 0) {
                    throw new HttpException(
                        'Line ' . ($index + 1) . ' has both a debit and a credit.',
                        422
                    );
                }

                if ($lineDebit <= 0 && $lineCredit <= 0) {
                    throw new HttpException(
                        'Line ' . ($index + 1) . ' has no amount.',
                        422
                    );
                }

                $debit  += $lineDebit;
                $credit += $lineCredit;

                $resolved[] = [
                    'account_id' => $accountId,
                    'debit'      => $lineDebit,
                    'credit'     => $lineCredit,
                    'memo'       => $line['memo'] ?? null,
                    'department' => $line['department'] ?? null,
                    'outlet_id'  => $line['outlet_id'] ?? null,
                    'line_order' => $index,
                ];
            }

            $debit  = round($debit, 2);
            $credit = round($credit, 2);

            // Tolerance of a cent, because rounding a tax split across several
            // lines legitimately lands a cent out.
            if (abs($debit - $credit) > 0.01) {
                throw new HttpException(sprintf(
                    'The journal does not balance: debits %s, credits %s, difference %s.',
                    number_format($debit, 2),
                    number_format($credit, 2),
                    number_format($debit - $credit, 2)
                ), 422);
            }

            $sourceRef = $data['source_ref'] ?? null;

            // Idempotency for automatic postings: a re-run of the night audit or
            // a retried goods receipt must not post the same journal twice.
            if ($sourceRef !== null) {
                $existing = DB::selectOne(
                    'SELECT * FROM gl_journals WHERE source_ref = ?',
                    [$sourceRef]
                );

                if ($existing !== null) {
                    return $this->detail((int) $existing['id']) + ['duplicate' => true];
                }
            }

            $journalId = DB::insert('gl_journals', [
                'journal_number' => $this->nextNumber(),
                'journal_date'   => $data['journal_date'] ?? SystemConfig::businessDate(),
                'source'         => $data['source'] ?? 'MANUAL',
                'source_type'    => $data['source_type'] ?? null,
                'source_id'      => $data['source_id'] ?? null,
                'source_ref'     => $sourceRef,
                'memo'           => $data['memo'],
                'total_debit'    => $debit,
                'total_credit'   => $credit,
                'posted_by'      => $userId,
            ]);

            foreach ($resolved as $line) {
                DB::insert('gl_journal_lines', ['journal_id' => $journalId] + $line);
            }

            AuditLog::record($userId, 'GL_JOURNAL_POSTED', 'gl_journal', $journalId, null, [
                'memo'  => $data['memo'],
                'total' => $debit,
            ]);

            return $this->detail($journalId) + ['duplicate' => false];
        });
    }

    /**
     * Reverse a journal with an equal and opposite one.
     */
    public function reverse(int $journalId, string $reason, int $userId): array
    {
        return DB::transaction(function () use ($journalId, $reason, $userId): array {
            $original = DB::selectOne('SELECT * FROM gl_journals WHERE id = ? FOR UPDATE', [$journalId]);

            if ($original === null) {
                throw HttpException::notFound('Journal ' . $journalId);
            }

            $already = DB::selectOne(
                'SELECT id FROM gl_journals WHERE reverses_id = ?',
                [$journalId]
            );

            if ($already !== null) {
                throw HttpException::conflict('That journal has already been reversed.');
            }

            $lines = DB::select(
                'SELECT * FROM gl_journal_lines WHERE journal_id = ? ORDER BY line_order',
                [$journalId]
            );

            $reversalId = DB::insert('gl_journals', [
                'journal_number' => $this->nextNumber(),
                'journal_date'   => SystemConfig::businessDate(),
                'source'         => $original['source'],
                'source_type'    => $original['source_type'],
                'source_id'      => $original['source_id'],
                // Not the original's source_ref: that column is unique, and the
                // reversal is a distinct event.
                'source_ref'     => null,
                'memo'           => 'REVERSAL of ' . $original['journal_number'] . ' — ' . $reason,
                'total_debit'    => $original['total_credit'],
                'total_credit'   => $original['total_debit'],
                'reverses_id'    => $journalId,
                'posted_by'      => $userId,
            ]);

            foreach ($lines as $index => $line) {
                DB::insert('gl_journal_lines', [
                    'journal_id' => $reversalId,
                    'account_id' => (int) $line['account_id'],
                    // Swapped, so the pair nets to zero.
                    'debit'      => $line['credit'],
                    'credit'     => $line['debit'],
                    'memo'       => 'Reversal: ' . ($line['memo'] ?? ''),
                    'department' => $line['department'],
                    'outlet_id'  => $line['outlet_id'],
                    'line_order' => $index,
                ]);
            }

            AuditLog::record($userId, 'GL_JOURNAL_REVERSED', 'gl_journal', $journalId, null, [
                'reason'      => $reason,
                'reversal_id' => $reversalId,
            ]);

            return $this->detail($reversalId);
        });
    }

    /**
     * Resolve an account id, code or system key to an id.
     *
     * @param int|string $account
     */
    public function resolveAccount(int|string $account): int
    {
        if (is_int($account) || ctype_digit((string) $account)) {
            $row = DB::selectOne('SELECT id FROM gl_accounts WHERE id = ?', [(int) $account]);
        } else {
            $row = DB::selectOne(
                'SELECT id FROM gl_accounts WHERE system_key = ? OR code = ? LIMIT 1',
                [$account, $account]
            );
        }

        if ($row === null) {
            // Named explicitly: a misconfigured chart of accounts is far easier
            // to fix when the message says which key is missing.
            throw new HttpException(
                'No ledger account matches "' . $account . '". Check the chart of accounts.',
                422
            );
        }

        return (int) $row['id'];
    }

    // -- Reports -------------------------------------------------------------

    /**
     * Trial balance per account for a period.
     *
     * @return array<string, mixed>
     */
    public function trialBalance(string $from, string $to): array
    {
        $rows = DB::select(
            "SELECT a.id, a.code, a.name, a.account_type, a.normal_balance,
                    COALESCE(SUM(l.debit), 0)  AS debit,
                    COALESCE(SUM(l.credit), 0) AS credit,
                    CASE a.normal_balance
                        WHEN 'DEBIT' THEN COALESCE(SUM(l.debit) - SUM(l.credit), 0)
                        ELSE              COALESCE(SUM(l.credit) - SUM(l.debit), 0)
                    END AS balance
               FROM gl_accounts a
               LEFT JOIN gl_journal_lines l ON l.account_id = a.id
               LEFT JOIN gl_journals j      ON j.id = l.journal_id
                    AND j.journal_date BETWEEN ? AND ?
              WHERE a.is_active = 1
                AND (j.id IS NOT NULL OR l.id IS NULL)
              GROUP BY a.id, a.code, a.name, a.account_type, a.normal_balance
              HAVING debit <> 0 OR credit <> 0
              ORDER BY a.code",
            [$from, $to]
        );

        $debit = 0.0;
        $credit = 0.0;

        foreach ($rows as $row) {
            $debit  += (float) $row['debit'];
            $credit += (float) $row['credit'];
        }

        return [
            'from'         => $from,
            'to'           => $to,
            'accounts'     => $rows,
            'total_debit'  => round($debit, 2),
            'total_credit' => round($credit, 2),
            // Should be zero. Surfaced rather than asserted, so a historical
            // imbalance is visible instead of throwing on every report.
            'difference'   => round($debit - $credit, 2),
            'balanced'     => abs($debit - $credit) <= 0.01,
        ];
    }

    /**
     * Profit and loss for a period.
     *
     * @return array<string, mixed>
     */
    public function profitAndLoss(string $from, string $to): array
    {
        $rows = DB::select(
            "SELECT a.code, a.name, a.account_type,
                    CASE a.normal_balance
                        WHEN 'CREDIT' THEN COALESCE(SUM(l.credit) - SUM(l.debit), 0)
                        ELSE               COALESCE(SUM(l.debit) - SUM(l.credit), 0)
                    END AS amount
               FROM gl_accounts a
               JOIN gl_journal_lines l ON l.account_id = a.id
               JOIN gl_journals j      ON j.id = l.journal_id
              WHERE a.account_type IN ('INCOME','EXPENSE')
                AND j.journal_date BETWEEN ? AND ?
              GROUP BY a.id, a.code, a.name, a.account_type, a.normal_balance
              HAVING amount <> 0
              ORDER BY a.code",
            [$from, $to]
        );

        $income  = [];
        $expense = [];
        $totalIncome  = 0.0;
        $totalExpense = 0.0;

        foreach ($rows as $row) {
            $amount = round((float) $row['amount'], 2);

            if ($row['account_type'] === 'INCOME') {
                $income[] = $row + ['amount' => $amount];
                $totalIncome += $amount;
            } else {
                $expense[] = $row + ['amount' => $amount];
                $totalExpense += $amount;
            }
        }

        // Cost of sales is 5xxx by convention, so gross profit can be shown
        // separately from operating expenses without a separate account flag.
        $costOfSales = 0.0;

        foreach ($expense as $line) {
            if (str_starts_with((string) $line['code'], '5')) {
                $costOfSales += (float) $line['amount'];
            }
        }

        return [
            'from'            => $from,
            'to'              => $to,
            'currency'        => SystemConfig::currency(),
            'income'          => $income,
            'expense'         => $expense,
            'total_income'    => round($totalIncome, 2),
            'cost_of_sales'   => round($costOfSales, 2),
            'gross_profit'    => round($totalIncome - $costOfSales, 2),
            'total_expense'   => round($totalExpense, 2),
            'net_profit'      => round($totalIncome - $totalExpense, 2),
            'margin_pct'      => $totalIncome > 0
                ? round((($totalIncome - $totalExpense) / $totalIncome) * 100, 1)
                : 0.0,
        ];
    }

    /**
     * One account's movements, with a running balance.
     *
     * @return array<string, mixed>
     */
    public function accountLedger(int $accountId, string $from, string $to): array
    {
        $account = DB::selectOne('SELECT * FROM gl_accounts WHERE id = ?', [$accountId]);

        if ($account === null) {
            throw HttpException::notFound('Account ' . $accountId);
        }

        // Everything before the window, so the running balance starts from the
        // right place rather than from zero.
        $opening = DB::selectOne(
            "SELECT CASE ?
                        WHEN 'DEBIT' THEN COALESCE(SUM(l.debit) - SUM(l.credit), 0)
                        ELSE              COALESCE(SUM(l.credit) - SUM(l.debit), 0)
                    END AS balance
               FROM gl_journal_lines l
               JOIN gl_journals j ON j.id = l.journal_id
              WHERE l.account_id = ? AND j.journal_date < ?",
            [$account['normal_balance'], $accountId, $from]
        );

        $lines = DB::select(
            'SELECT l.*, j.journal_number, j.journal_date, j.memo AS journal_memo,
                    j.source, j.source_type, j.source_id, u.full_name AS posted_by_name
               FROM gl_journal_lines l
               JOIN gl_journals j ON j.id = l.journal_id
               LEFT JOIN users u  ON u.id = j.posted_by
              WHERE l.account_id = ? AND j.journal_date BETWEEN ? AND ?
              ORDER BY j.journal_date, j.id, l.line_order',
            [$accountId, $from, $to]
        );

        $running = round((float) ($opening['balance'] ?? 0), 2);
        $isDebit = $account['normal_balance'] === 'DEBIT';

        foreach ($lines as &$line) {
            $running += $isDebit
                ? (float) $line['debit'] - (float) $line['credit']
                : (float) $line['credit'] - (float) $line['debit'];

            $line['running_balance'] = round($running, 2);
        }
        unset($line);

        return [
            'account'         => $account,
            'opening_balance' => round((float) ($opening['balance'] ?? 0), 2),
            'closing_balance' => round($running, 2),
            'lines'           => $lines,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function chartOfAccounts(): array
    {
        return DB::select('SELECT * FROM gl_account_balances ORDER BY code');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function journals(?string $from = null, ?string $to = null, ?string $source = null): array
    {
        $where    = [];
        $bindings = [];

        if ($from !== null && $to !== null) {
            $where[]    = 'j.journal_date BETWEEN ? AND ?';
            $bindings[] = $from;
            $bindings[] = $to;
        }

        if ($source !== null && $source !== '') {
            $where[]    = 'j.source = ?';
            $bindings[] = $source;
        }

        $clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        return DB::select(
            'SELECT j.*, u.full_name AS posted_by_name,
                    (SELECT COUNT(*) FROM gl_journal_lines l WHERE l.journal_id = j.id) AS line_count,
                    r.journal_number AS reverses_number
               FROM gl_journals j
               LEFT JOIN users u        ON u.id = j.posted_by
               LEFT JOIN gl_journals r  ON r.id = j.reverses_id'
            . $clause
            . ' ORDER BY j.journal_date DESC, j.id DESC LIMIT 300',
            $bindings
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $journalId): array
    {
        $journal = DB::selectOne(
            'SELECT j.*, u.full_name AS posted_by_name
               FROM gl_journals j LEFT JOIN users u ON u.id = j.posted_by
              WHERE j.id = ?',
            [$journalId]
        );

        if ($journal === null) {
            throw HttpException::notFound('Journal ' . $journalId);
        }

        $journal['lines'] = DB::select(
            'SELECT l.*, a.code AS account_code, a.name AS account_name, a.account_type
               FROM gl_journal_lines l
               JOIN gl_accounts a ON a.id = l.account_id
              WHERE l.journal_id = ?
              ORDER BY l.line_order',
            [$journalId]
        );

        return $journal;
    }

    private function nextNumber(): string
    {
        $row = DB::selectOne(
            'SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(journal_number, "-", -1) AS UNSIGNED)), 0) AS last
               FROM gl_journals WHERE journal_number LIKE "JV-%"'
        );

        return sprintf('JV-%06d', ((int) ($row['last'] ?? 0)) + 1);
    }
}
