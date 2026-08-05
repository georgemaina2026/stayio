<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;

/**
 * Laundry: guest garments and the property's own linen.
 *
 * The two are priced differently on purpose. A guest order is revenue and posts
 * to their folio at `price_guest`; a housekeeping, restaurant or staff order is
 * an internal cost tracked at `cost_operation` and posts to nobody. Charging a
 * guest for the hotel's own sheets is the mistake this separation prevents.
 */
final class LaundryService
{
    public function __construct(
        private readonly FolioService $folios = new FolioService(),
    ) {
    }

    /** Order types that belong to the property, not a guest. */
    private const INTERNAL = ['HOUSEKEEPING', 'RESTAURANT', 'STAFF'];

    private const FLOW = [
        'PICKUP'   => ['WASHING', 'CANCELLED'],
        'WASHING'  => ['PRESSING', 'CANCELLED'],
        'PRESSING' => ['READY'],
        'READY'    => ['DELIVERED'],
    ];

    /**
     * Take in an order.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{laundry_item_id:int, quantity?:int, color?:string, fabric_notes?:string}> $lines
     * @return array<string, mixed>
     */
    public function create(array $data, array $lines, int $userId): array
    {
        if ($lines === []) {
            throw new HttpException('A laundry order needs at least one item.', 422);
        }

        $type = (string) ($data['order_type'] ?? 'GUEST');

        if ($type === 'GUEST' && empty($data['room_id'])) {
            throw new HttpException('A guest order needs the room it came from.', 422);
        }

        return DB::transaction(function () use ($data, $lines, $type, $userId): array {
            $isInternal = in_array($type, self::INTERNAL, true);
            $express    = !empty($data['is_express']);
            $total      = 0.0;
            $slowest    = 24;

            $orderId = DB::insert('laundry_orders', [
                'order_number' => $this->nextNumber(),
                'order_type'   => $type,
                'room_id'      => $data['room_id'] ?? null,
                'guest_id'     => $data['guest_id'] ?? null,
                'status'       => 'PICKUP',
                'is_express'   => $express ? 1 : 0,
                'pickup_time'  => date('Y-m-d H:i:s'),
            ]);

            foreach ($lines as $line) {
                $item = DB::selectOne(
                    'SELECT * FROM laundry_items WHERE id = ? AND is_active = 1',
                    [(int) $line['laundry_item_id']]
                );

                if ($item === null) {
                    throw HttpException::notFound('Laundry item ' . $line['laundry_item_id']);
                }

                $quantity = max(1, (int) ($line['quantity'] ?? 1));

                // Internal work is costed, not charged.
                $unit = $isInternal
                    ? (float) $item['cost_operation']
                    : (float) $item['price_guest'];

                // Express is half the turnaround at a 50% premium, which is the
                // usual arrangement and keeps the promise on the ticket honest.
                if ($express && !$isInternal) {
                    $unit = round($unit * 1.5, 2);
                }

                DB::insert('laundry_order_items', [
                    'laundry_order_id' => $orderId,
                    'laundry_item_id'  => (int) $item['id'],
                    'quantity'         => $quantity,
                    'unit_price'       => $unit,
                    'color'            => $line['color'] ?? null,
                    'fabric_notes'     => $line['fabric_notes'] ?? null,
                ]);

                $total  += $unit * $quantity;
                $slowest = max($slowest, (int) $item['turnaround_hours']);
            }

            $hours = $express ? (int) ceil($slowest / 2) : $slowest;

            DB::update('laundry_orders', [
                'total_amount'  => round($total, 2),
                'promised_time' => date('Y-m-d H:i:s', time() + ($hours * 3600)),
            ], 'id = :where_id', ['where_id' => $orderId]);

            AuditLog::record($userId, 'LAUNDRY_CREATED', 'laundry_order', $orderId, null, [
                'type'  => $type,
                'total' => round($total, 2),
            ]);

            return $this->detail($orderId);
        });
    }

    /**
     * Advance an order through the workflow.
     */
    public function advance(int $orderId, string $status, int $userId): array
    {
        return DB::transaction(function () use ($orderId, $status, $userId): array {
            $order = DB::selectOne('SELECT * FROM laundry_orders WHERE id = ? FOR UPDATE', [$orderId]);

            if ($order === null) {
                throw HttpException::notFound('Laundry order ' . $orderId);
            }

            $from = (string) $order['status'];

            if (!in_array($status, self::FLOW[$from] ?? [], true)) {
                throw HttpException::conflict(sprintf(
                    'A %s order cannot move to %s.',
                    strtolower($from),
                    strtolower($status)
                ));
            }

            $values = ['status' => $status];

            if ($status === 'DELIVERED') {
                $values['delivery_time'] = date('Y-m-d H:i:s');
            }

            DB::update('laundry_orders', $values, 'id = :where_id', ['where_id' => $orderId]);

            // Charged on delivery, not on pickup: a guest should not be billed
            // for a shirt they have not had back, and an order cancelled mid-way
            // then never reaches the folio at all.
            if ($status === 'DELIVERED') {
                $this->postToFolio($orderId, $userId);
            }

            return $this->detail($orderId);
        });
    }

    /**
     * Charge a delivered guest order to the room's folio.
     *
     * Internal orders return silently — there is nobody to bill.
     */
    public function postToFolio(int $orderId, int $userId): void
    {
        $order = DB::selectOne('SELECT * FROM laundry_orders WHERE id = ?', [$orderId]);

        if ($order === null || in_array($order['order_type'], self::INTERNAL, true)) {
            return;
        }

        if ((int) $order['posted_to_folio'] === 1 || (float) $order['total_amount'] <= 0) {
            return;
        }

        $businessDate = SystemConfig::businessDate();

        $folio = DB::selectOne(
            "SELECT f.id
               FROM reservation_rooms rr
               JOIN reservations res ON res.id = rr.reservation_id
               JOIN folios f         ON f.reservation_id = res.id AND f.status = 'OPEN'
              WHERE rr.room_id = ?
                AND res.status = 'CHECKED_IN'
                AND ? >= res.check_in AND ? < res.check_out
              LIMIT 1",
            [(int) $order['room_id'], $businessDate, $businessDate]
        );

        if ($folio === null) {
            // The guest has already left. The order stays unposted and shows on
            // the board as such, rather than the charge being lost silently.
            AuditLog::record($userId, 'LAUNDRY_UNPOSTED', 'laundry_order', $orderId, null, [
                'reason' => 'No open folio for that room — guest already departed',
            ]);

            return;
        }

        $charge = $this->folios->postCharge(
            (int) $folio['id'],
            'LAUNDRY',
            'Laundry ' . $order['order_number'],
            (float) $order['total_amount'],
            $userId,
            'LAUNDRY-' . $order['order_number']
        );

        DB::update('laundry_orders', [
            'posted_to_folio'      => 1,
            'folio_transaction_id' => $charge['transaction']['id'] ?? null,
        ], 'id = :where_id', ['where_id' => $orderId]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listing(?string $status = null, ?string $type = null): array
    {
        $where    = [];
        $bindings = [];

        if ($status !== null && $status !== '') {
            $where[]    = 'o.status = ?';
            $bindings[] = $status;
        }

        if ($type !== null && $type !== '') {
            $where[]    = 'o.order_type = ?';
            $bindings[] = $type;
        }

        $clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        return DB::select(
            "SELECT o.*, r.room_number,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name,
                    (SELECT COUNT(*) FROM laundry_order_items i
                      WHERE i.laundry_order_id = o.id) AS line_count,
                    (SELECT SUM(quantity) FROM laundry_order_items i
                      WHERE i.laundry_order_id = o.id) AS piece_count,
                    TIMESTAMPDIFF(HOUR, NOW(), o.promised_time) AS hours_remaining
               FROM laundry_orders o
               LEFT JOIN rooms r  ON r.id = o.room_id
               LEFT JOIN guests g ON g.id = o.guest_id"
            . $clause
            . ' ORDER BY FIELD(o.status,"PICKUP","WASHING","PRESSING","READY","DELIVERED","CANCELLED"),'
            . ' o.promised_time LIMIT 300',
            $bindings
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $orderId): array
    {
        $order = DB::selectOne(
            "SELECT o.*, r.room_number,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name
               FROM laundry_orders o
               LEFT JOIN rooms r  ON r.id = o.room_id
               LEFT JOIN guests g ON g.id = o.guest_id
              WHERE o.id = ?",
            [$orderId]
        );

        if ($order === null) {
            throw HttpException::notFound('Laundry order ' . $orderId);
        }

        $order['items'] = DB::select(
            'SELECT i.*, li.item_name, li.item_type, li.service_type
               FROM laundry_order_items i
               JOIN laundry_items li ON li.id = i.laundry_item_id
              WHERE i.laundry_order_id = ?',
            [$orderId]
        );

        return $order;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function priceList(): array
    {
        return DB::select(
            'SELECT * FROM laundry_items WHERE is_active = 1
              ORDER BY item_type, item_name'
        );
    }

    private function nextNumber(): string
    {
        $row = DB::selectOne(
            'SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(order_number, "-", -1) AS UNSIGNED)), 0) AS last
               FROM laundry_orders WHERE order_number LIKE "LDY-%"'
        );

        return sprintf('LDY-%06d', ((int) ($row['last'] ?? 0)) + 1);
    }
}
