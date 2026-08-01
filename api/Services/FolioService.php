<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\Folio;
use Stayio\Models\SystemConfig;

/**
 * Posting to guest folios.
 *
 * The ledger is append-only. Nothing here updates or deletes a
 * folio_transactions row: a correction is a reversing entry that points back at
 * the row it cancels. That is what makes the night audit able to prove a
 * balance, and why folio_balance_view can detect drift between the cached
 * folios.balance and the sum of its transactions.
 *
 * The cached balance itself is maintained by the trg_folio_balance_insert
 * trigger, so nothing in this class writes folios.balance directly — doing so
 * would double-count.
 */
final class FolioService
{
    /**
     * Post a charge (debit) to a folio.
     *
     * @param string|null $reference Idempotency key. If a transaction with this
     *        reference already exists on this folio the existing row is
     *        returned untouched, so a client retrying a request whose response
     *        it never saw cannot charge the guest twice.
     * @return array{transaction: array<string,mixed>, folio: array<string,mixed>, duplicate: bool}
     */
    public function postCharge(
        int $folioId,
        string $departmentCode,
        string $description,
        float $amount,
        int $postedBy,
        ?string $reference = null,
    ): array {
        if ($amount <= 0) {
            throw new HttpException('A charge must be greater than zero.', 422);
        }

        return DB::transaction(function () use (
            $folioId, $departmentCode, $description, $amount, $postedBy, $reference
        ): array {
            // Lock the folio row for the duration. Two tills charging the same
            // room at the same moment then serialise, so the duplicate check
            // below cannot be raced.
            $folio = DB::selectOne('SELECT * FROM folios WHERE id = ? FOR UPDATE', [$folioId]);

            if ($folio === null) {
                throw HttpException::notFound('Folio ' . $folioId);
            }

            if ($folio['status'] !== 'OPEN') {
                throw HttpException::conflict(
                    'Folio ' . $folio['folio_number'] . ' is ' . strtolower((string) $folio['status'])
                    . ' and cannot take new charges.'
                );
            }

            if ($reference !== null && $reference !== '') {
                $existing = Folio::findByReference($folioId, $reference);

                if ($existing !== null) {
                    // Already posted. Report success with the original row
                    // rather than an error: the caller's intent is satisfied.
                    return [
                        'transaction' => $existing,
                        'folio'       => Folio::detail($folioId) ?? $folio,
                        'duplicate'   => true,
                    ];
                }
            }

            $id = DB::insert('folio_transactions', [
                'folio_id'        => $folioId,
                'tx_date'         => date('Y-m-d H:i:s'),
                'department_code' => $departmentCode,
                'description'     => $description,
                'debit'           => round($amount, 2),
                'credit'          => 0,
                'reference'       => $reference,
                'posted_by'       => $postedBy,
            ]);

            AuditLog::record(
                $postedBy,
                'FOLIO_CHARGE',
                'folio',
                $folioId,
                null,
                [
                    'amount'     => round($amount, 2),
                    'department' => $departmentCode,
                    'reference'  => $reference,
                ]
            );

            return [
                'transaction' => DB::selectOne('SELECT * FROM folio_transactions WHERE id = ?', [$id]) ?? [],
                'folio'       => Folio::detail($folioId) ?? $folio,
                'duplicate'   => false,
            ];
        });
    }

    /**
     * Post a payment (credit) to a folio, and record it in `payments`.
     *
     * @return array{transaction: array<string,mixed>, folio: array<string,mixed>, payment_id: int}
     */
    public function postPayment(
        int $folioId,
        string $method,
        float $amount,
        int $receivedBy,
        ?string $reference = null,
        ?string $cardLastFour = null,
    ): array {
        if ($amount <= 0) {
            throw new HttpException('A payment must be greater than zero.', 422);
        }

        $ledgerMethod = match ($method) {
            'CASH'                        => 'CASH',
            'CREDIT_CARD', 'DEBIT_CARD'   => 'CARD',
            'MOBILE_MONEY'                => 'MOBILE_MONEY',
            'BANK_TRANSFER'               => 'BANK_TRANSFER',
            default                       => throw new HttpException("Unknown payment method '{$method}'.", 422),
        };

        return DB::transaction(function () use (
            $folioId, $method, $ledgerMethod, $amount, $receivedBy, $reference, $cardLastFour
        ): array {
            $folio = DB::selectOne('SELECT * FROM folios WHERE id = ? FOR UPDATE', [$folioId]);

            if ($folio === null) {
                throw HttpException::notFound('Folio ' . $folioId);
            }

            $transactionId = DB::insert('folio_transactions', [
                'folio_id'        => $folioId,
                'tx_date'         => date('Y-m-d H:i:s'),
                'department_code' => 'PAYMENT',
                'description'     => 'Payment - ' . str_replace('_', ' ', $method),
                'debit'           => 0,
                'credit'          => round($amount, 2),
                'payment_method'  => $ledgerMethod,
                'reference'       => $reference,
                'posted_by'       => $receivedBy,
            ]);

            $paymentId = DB::insert('payments', [
                'folio_id'       => $folioId,
                'amount'         => round($amount, 2),
                'method'         => $method,
                'card_last_four' => $cardLastFour,
                'auth_code'      => $reference,
                'status'         => 'CAPTURED',
                'transaction_id' => $transactionId,
                'received_by'    => $receivedBy,
            ]);

            AuditLog::record($receivedBy, 'FOLIO_PAYMENT', 'folio', $folioId, null, [
                'amount' => round($amount, 2),
                'method' => $method,
            ]);

            return [
                'transaction' => DB::selectOne('SELECT * FROM folio_transactions WHERE id = ?', [$transactionId]) ?? [],
                'folio'       => Folio::detail($folioId) ?? $folio,
                'payment_id'  => $paymentId,
            ];
        });
    }

    /**
     * Reverse an existing transaction with an equal and opposite entry.
     *
     * The original row is left exactly as posted; `reverses_id` on the new row
     * records what it cancels, so both remain visible on the guest's bill and
     * the trail explains itself.
     *
     * @return array<string, mixed> The reversing transaction.
     */
    public function reverse(int $transactionId, string $reason, int $postedBy): array
    {
        return DB::transaction(function () use ($transactionId, $reason, $postedBy): array {
            $original = DB::selectOne(
                'SELECT * FROM folio_transactions WHERE id = ? FOR UPDATE',
                [$transactionId]
            );

            if ($original === null) {
                throw HttpException::notFound('Transaction ' . $transactionId);
            }

            $already = DB::selectOne(
                'SELECT id FROM folio_transactions WHERE reverses_id = ?',
                [$transactionId]
            );

            if ($already !== null) {
                throw HttpException::conflict('That transaction has already been reversed.');
            }

            $id = DB::insert('folio_transactions', [
                'folio_id'        => (int) $original['folio_id'],
                'tx_date'         => date('Y-m-d H:i:s'),
                'department_code' => $original['department_code'],
                'description'     => 'REVERSAL: ' . $original['description'] . ' — ' . $reason,
                // Swapped, so the pair sums to zero.
                'debit'           => $original['credit'],
                'credit'          => $original['debit'],
                'reference'       => $original['reference'],
                'reverses_id'     => $transactionId,
                'posted_by'       => $postedBy,
            ]);

            AuditLog::record($postedBy, 'FOLIO_REVERSAL', 'folio', (int) $original['folio_id'], $original, [
                'reason'         => $reason,
                'reversal_id'    => $id,
            ]);

            return DB::selectOne('SELECT * FROM folio_transactions WHERE id = ?', [$id]) ?? [];
        });
    }

    /**
     * Open a folio for a reservation, or return the one already open.
     */
    public function openForReservation(int $reservationId, int $guestId, string $type = 'GUEST'): array
    {
        $existing = DB::selectOne(
            "SELECT * FROM folios WHERE reservation_id = ? AND status = 'OPEN' LIMIT 1",
            [$reservationId]
        );

        if ($existing !== null) {
            return $existing;
        }

        $id = Folio::create([
            'folio_number'   => Folio::nextFolioNumber(),
            'reservation_id' => $reservationId,
            'guest_id'       => $guestId,
            'folio_type'     => $type,
            'status'         => 'OPEN',
        ]);

        return Folio::find($id) ?? [];
    }

    /**
     * Close a folio. Refuses while money is outstanding.
     */
    public function close(int $folioId, int $userId): array
    {
        return DB::transaction(function () use ($folioId, $userId): array {
            $folio = DB::selectOne('SELECT * FROM folios WHERE id = ? FOR UPDATE', [$folioId]);

            if ($folio === null) {
                throw HttpException::notFound('Folio ' . $folioId);
            }

            if (abs((float) $folio['balance']) > 0.01) {
                throw HttpException::conflict(sprintf(
                    'Folio %s still has a balance of %s %s.',
                    $folio['folio_number'],
                    SystemConfig::currency(),
                    number_format((float) $folio['balance'], 2)
                ));
            }

            Folio::updateById($folioId, [
                'status'    => 'CLOSED',
                'closed_at' => date('Y-m-d H:i:s'),
            ]);

            AuditLog::record($userId, 'FOLIO_CLOSED', 'folio', $folioId);

            return Folio::detail($folioId) ?? [];
        });
    }
}
