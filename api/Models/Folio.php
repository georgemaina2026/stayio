<?php

declare(strict_types=1);

namespace Stayio\Models;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class Folio extends Model
{
    protected static string $table = 'folios';

    protected static array $fillable = [
        'folio_number', 'reservation_id', 'guest_id', 'folio_type', 'status', 'closed_at',
    ];

    /**
     * Guests currently in house on the property's business date, with their
     * open folio.
     *
     * This is what the POS room-charge lookup reads: a bill can only be charged
     * to a room that has a guest in it right now and a folio still open. The
     * date test uses >= check_in and < check_out, so a guest departing today is
     * excluded — their folio is being settled at the desk, not accruing bar
     * tabs.
     *
     * @param string|null $search Room number, guest name or reservation code.
     * @return array<int, array<string, mixed>>
     */
    public static function inHouse(?string $search = null): array
    {
        $businessDate = SystemConfig::businessDate();
        $bindings     = [$businessDate, $businessDate];
        $filter       = '';

        if ($search !== null && $search !== '') {
            $filter = " AND (r.room_number LIKE ?
                          OR res.reservation_code LIKE ?
                          OR CONCAT(g.first_name, ' ', g.last_name) LIKE ?)";
            $term = '%' . $search . '%';
            $bindings[] = $term;
            $bindings[] = $term;
            $bindings[] = $term;
        }

        return DB::select(
            "SELECT
                 f.id                AS folio_id,
                 f.folio_number,
                 f.balance,
                 f.status            AS folio_status,
                 res.id              AS reservation_id,
                 res.reservation_code,
                 res.check_out,
                 r.id                AS room_id,
                 r.room_number,
                 g.id                AS guest_id,
                 TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name,
                 g.vip_level
             FROM reservations res
             JOIN reservation_rooms rr ON rr.reservation_id = res.id
             JOIN rooms r              ON r.id = rr.room_id
             JOIN guests g             ON g.id = res.guest_id
             JOIN folios f             ON f.reservation_id = res.id AND f.status = 'OPEN'
             WHERE res.status = 'CHECKED_IN'
               AND ? >= res.check_in
               AND ? <  res.check_out
               {$filter}
             ORDER BY r.room_number",
            $bindings
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function detail(int $folioId): ?array
    {
        return DB::selectOne(
            "SELECT f.*,
                    res.reservation_code, res.status AS reservation_status,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name,
                    (SELECT GROUP_CONCAT(r.room_number ORDER BY r.room_number)
                       FROM reservation_rooms rr
                       JOIN rooms r ON r.id = rr.room_id
                      WHERE rr.reservation_id = res.id) AS room_numbers
               FROM folios f
               LEFT JOIN reservations res ON res.id = f.reservation_id
               LEFT JOIN guests g         ON g.id = f.guest_id
              WHERE f.id = ?",
            [$folioId]
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function transactions(int $folioId): array
    {
        return DB::select(
            'SELECT ft.*, u.full_name AS posted_by_name
               FROM folio_transactions ft
               LEFT JOIN users u ON u.id = ft.posted_by
              WHERE ft.folio_id = ?
              ORDER BY ft.tx_date, ft.id',
            [$folioId]
        );
    }

    /**
     * Has a transaction with this reference already been posted to this folio?
     *
     * The idempotency check behind room charges: the POS retries a failed post
     * with the same receipt reference, and this is what stops the retry
     * charging the guest twice.
     *
     * @return array<string, mixed>|null The existing row, if any.
     */
    public static function findByReference(int $folioId, string $reference): ?array
    {
        return DB::selectOne(
            'SELECT * FROM folio_transactions WHERE folio_id = ? AND reference = ? LIMIT 1',
            [$folioId, $reference]
        );
    }

    public static function nextFolioNumber(): string
    {
        $prefix = SystemConfig::get('folio_prefix', 'FOL') ?? 'FOL';

        $row = DB::selectOne(
            'SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(folio_number, "-", -1) AS UNSIGNED)), 0) AS last
               FROM folios WHERE folio_number LIKE ?',
            [$prefix . '-%']
        );

        return sprintf('%s-%06d', $prefix, ((int) ($row['last'] ?? 0)) + 1);
    }
}
