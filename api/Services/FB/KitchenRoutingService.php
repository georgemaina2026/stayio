<?php

declare(strict_types=1);

namespace Stayio\Services\FB;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\FB\FBOrder;
use Stayio\Models\KDS\KDSAuditLog;
use Stayio\Models\KDS\KDSTicket;
use Stayio\Models\KDS\KDSTicketItem;

/**
 * Fans one F&B order out into one KDS ticket per station.
 *
 * A three-course order can produce three tickets — cold kitchen, hot kitchen,
 * bar — each with its own clock, so the pass can see what is holding a table up.
 */
final class KitchenRoutingService
{
    public function __construct(
        private readonly AllergyDetectionService $allergies = new AllergyDetectionService(),
    ) {
    }

    /**
     * @return array<int, array<string, mixed>> The tickets created.
     */
    public function send(int $orderId, string $actor): array
    {
        return DB::transaction(function () use ($orderId, $actor): array {
            $order = DB::selectOne('SELECT * FROM fb_orders WHERE id = ? FOR UPDATE', [$orderId]);

            if ($order === null) {
                throw HttpException::notFound('Order ' . $orderId);
            }

            if ($order['status'] !== 'OPEN') {
                throw HttpException::conflict('Order already sent to the kitchen');
            }

            $lines = FBOrder::itemsWithStations($orderId);

            if ($lines === []) {
                throw HttpException::conflict('Order has no items to send');
            }

            $byStation = $this->groupByStation($lines);

            // Scanned across the order's lines, because that is where
            // instructions are captured. An allergy on any one item escalates
            // every ticket for the order: the hot line must know even if the
            // flagged dish is the cold line's, since cross-contamination is the
            // actual risk.
            $allergy  = $this->allergies->scanOrder($lines);
            $priority = $this->priorityFor($order, $allergy['has_allergy']);
            $room      = FBOrder::roomNumber($order['room_id'] === null ? null : (int) $order['room_id']);

            $tickets = [];

            foreach ($byStation as $stationId => $items) {
                $ticketId = KDSTicket::create([
                    'fb_order_id'   => $orderId,
                    'station_id'    => $stationId,
                    'ticket_number' => KDSTicket::nextNumber($stationId),
                    'source_type'   => $order['order_type'],
                    'table_number'  => $order['table_number'],
                    'room_number'   => $room,
                    'guest_name'    => $order['guest_name'],
                    'server_name'   => $actor,
                    'priority'      => $priority,
                    'status'        => 'NEW',
                    'item_count'    => count($items),
                ]);

                foreach ($items as $item) {
                    KDSTicketItem::create([
                        'kds_ticket_id'        => $ticketId,
                        'fb_order_item_id'     => $item['id'],
                        'menu_item_name'       => $item['menu_item_name'],
                        'quantity'             => $item['quantity'],
                        'special_instructions' => $item['special_instructions'],
                        'course'               => $this->courseFor($item),
                        'status'               => 'PENDING',
                    ]);
                }

                // Raised per ticket so each station's screen shows the warning
                // and each has to acknowledge it independently.
                if ($allergy['has_allergy']) {
                    $this->allergies->raise($ticketId, $allergy['matches']);
                }

                KDSAuditLog::record($ticketId, 'CREATED', $actor, null, 'NEW');

                $tickets[] = KDSTicket::withItems($ticketId);
            }

            DB::statement(
                "UPDATE fb_orders SET status = 'PREPARING' WHERE id = ?",
                [$orderId]
            );

            DB::statement(
                "UPDATE fb_order_items SET status = 'PREPARING' WHERE order_id = ? AND status = 'PENDING'",
                [$orderId]
            );

            return array_values(array_filter($tickets));
        });
    }

    /**
     * @param array<int, array<string, mixed>> $lines
     * @return array<int, array<int, array<string, mixed>>> Station id => lines.
     */
    private function groupByStation(array $lines): array
    {
        $grouped   = [];
        $unrouted  = [];

        foreach ($lines as $line) {
            if ($line['station_id'] === null) {
                $unrouted[] = $line['menu_item_name'];
                continue;
            }

            $grouped[(int) $line['station_id']][] = $line;
        }

        // Refusing is better than silently dropping food: an unrouted item would
        // never appear on any screen and the guest would simply never get it.
        if ($unrouted !== []) {
            throw HttpException::conflict(
                'No kitchen station mapped for: ' . implode(', ', array_unique($unrouted))
            );
        }

        return $grouped;
    }

    /**
     * Allergy notes outrank everything; room service is time-critical.
     *
     * The allergy decision is passed in rather than recomputed here: it comes
     * from AllergyDetectionService scanning the order's line-level
     * instructions. The previous version looked for the substring 'allerg' in
     * `$order['special_requests']`, a column fb_orders does not have, so it
     * never once returned ALLERGY.
     */
    private function priorityFor(array $order, bool $hasAllergy = false): string
    {
        if ($hasAllergy) {
            return 'ALLERGY';
        }

        if ($order['order_type'] === 'ROOM_SERVICE') {
            return 'RUSH';
        }

        return 'NORMAL';
    }

    /**
     * kds_ticket_items.course is an enum; menu_items has no course column yet,
     * so everything lands on MAIN until the menu is extended.
     *
     * TODO: add menu_items.course and read it here.
     */
    private function courseFor(array $item): string
    {
        return 'MAIN';
    }
}
