<?php

declare(strict_types=1);

namespace Stayio\Models;

use Stayio\Core\DB;
use Stayio\Core\Model;

final class Guest extends Model
{
    protected static string $table = 'guests';

    protected static array $fillable = [
        'first_name', 'last_name', 'email', 'phone', 'nationality',
        'id_type', 'id_number', 'date_of_birth', 'address', 'vip_level',
        'preferences', 'notes',
    ];

    /**
     * Search by name, email, phone, ID number or an existing reservation code.
     *
     * The reservation join is what makes the front desk usable: a guest ringing
     * about "booking RES-0042" is found by that, not only by their name.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function search(?string $term = null, int $limit = 50): array
    {
        $bindings = [];
        $where    = '';

        if ($term !== null && $term !== '') {
            $like  = '%' . $term . '%';
            $where = "WHERE g.first_name LIKE ?
                         OR g.last_name LIKE ?
                         OR CONCAT(g.first_name, ' ', g.last_name) LIKE ?
                         OR g.email LIKE ?
                         OR g.phone LIKE ?
                         OR g.id_number LIKE ?
                         OR EXISTS (SELECT 1 FROM reservations r
                                     WHERE r.guest_id = g.id AND r.reservation_code LIKE ?)";
            $bindings = array_fill(0, 7, $like);
        }

        return DB::select(
            "SELECT g.*,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS full_name,
                    (SELECT COUNT(*) FROM reservations r WHERE r.guest_id = g.id) AS stay_count,
                    (SELECT MAX(r.check_out) FROM reservations r
                      WHERE r.guest_id = g.id AND r.status = 'CHECKED_OUT') AS last_stay
               FROM guests g
               {$where}
              ORDER BY g.last_name, g.first_name
              LIMIT " . max(1, min($limit, 200)),
            $bindings
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function detail(int $id): ?array
    {
        $guest = DB::selectOne(
            "SELECT g.*,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS full_name
               FROM guests g WHERE g.id = ?",
            [$id]
        );

        if ($guest === null) {
            return null;
        }

        $decoded = json_decode((string) ($guest['preferences'] ?? '{}'), true);
        $guest['preferences'] = is_array($decoded) ? $decoded : [];

        $guest['history'] = DB::select(
            "SELECT r.id, r.reservation_code, r.status, r.check_in, r.check_out, r.total_amount,
                    (SELECT GROUP_CONCAT(rm.room_number ORDER BY rm.room_number)
                       FROM reservation_rooms rr
                       JOIN rooms rm ON rm.id = rr.room_id
                      WHERE rr.reservation_id = r.id) AS rooms
               FROM reservations r
              WHERE r.guest_id = ?
              ORDER BY r.check_in DESC
              LIMIT 25",
            [$id]
        );

        return $guest;
    }

    /**
     * Find an existing guest by identity document, so a returning guest is not
     * duplicated on every visit.
     *
     * @return array<string, mixed>|null
     */
    public static function findByDocument(?string $idType, ?string $idNumber): ?array
    {
        if ($idType === null || $idNumber === null || $idNumber === '') {
            return null;
        }

        return DB::selectOne(
            'SELECT * FROM guests WHERE id_type = ? AND id_number = ? LIMIT 1',
            [$idType, $idNumber]
        );
    }
}
