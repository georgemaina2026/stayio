<?php

declare(strict_types=1);

namespace Stayio\Http\Resources\KDS;

/**
 * Shapes a kds_tickets row for the KDS front end: numbers typed as numbers,
 * and the SLA band precomputed so the view never carries the threshold rules.
 */
final class KDSTicketResource
{
    /**
     * @param array<int, array<string, mixed>> $tickets
     * @return array<int, array<string, mixed>>
     */
    public static function collection(array $tickets): array
    {
        return array_map(static fn (array $t): array => self::make($t), $tickets);
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array<string, mixed>
     */
    public static function make(array $ticket): array
    {
        $elapsed = isset($ticket['elapsed_minutes']) ? (int) $ticket['elapsed_minutes'] : null;

        return [
            'id'             => (int) $ticket['id'],
            'fb_order_id'    => (int) $ticket['fb_order_id'],
            'station_id'     => (int) $ticket['station_id'],
            'station_name'   => $ticket['station_name'] ?? null,
            'ticket_number'  => $ticket['ticket_number'],
            'source_type'    => $ticket['source_type'],
            'table_number'   => $ticket['table_number'],
            'room_number'    => $ticket['room_number'],
            'guest_name'     => $ticket['guest_name'],
            'server_name'    => $ticket['server_name'],
            'priority'       => $ticket['priority'],
            'status'         => $ticket['status'],
            'item_count'     => (int) $ticket['item_count'],

            'created_at'     => $ticket['created_at'] ?? null,
            'started_at'     => $ticket['started_at'] ?? null,
            'ready_at'       => $ticket['ready_at'] ?? null,
            'served_at'      => $ticket['served_at'] ?? null,

            'elapsed_minutes' => $elapsed,
            'cooking_minutes' => isset($ticket['cooking_minutes']) ? (int) $ticket['cooking_minutes'] : null,
            'sla'             => self::sla($ticket, $elapsed),

            'items' => array_map(static function (array $item): array {
                return [
                    'id'                   => (int) $item['id'],
                    'fb_order_item_id'     => (int) $item['fb_order_item_id'],
                    'menu_item_name'       => $item['menu_item_name'],
                    'quantity'             => (int) $item['quantity'],
                    'special_instructions' => $item['special_instructions'],
                    'course'               => $item['course'],
                    'status'               => $item['status'],
                    'started_at'           => $item['started_at'],
                    'ready_at'             => $item['ready_at'],
                ];
            }, $ticket['items'] ?? []),
        ];
    }

    /**
     * OK / WARNING / CRITICAL against the station's own thresholds. Null when
     * the ticket was fetched without the station join.
     */
    private static function sla(array $ticket, ?int $elapsed): ?string
    {
        if ($elapsed === null || !isset($ticket['warning_minutes'], $ticket['critical_minutes'])) {
            return null;
        }

        if ($elapsed >= (int) $ticket['critical_minutes']) {
            return 'CRITICAL';
        }

        if ($elapsed >= (int) $ticket['warning_minutes']) {
            return 'WARNING';
        }

        return 'OK';
    }
}
