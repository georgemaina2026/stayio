<?php

declare(strict_types=1);

namespace Stayio\Services\FB;

use Stayio\Core\DB;

/**
 * Detects allergy warnings in an order's special instructions.
 *
 * Replaces api/Services/AllergyAlertService.php, which had no namespace, was
 * never referenced from anywhere, and could not have been autoloaded.
 *
 * The check that was actually running lived in KitchenRoutingService and had
 * two defects that made it dead code:
 *
 *   1. It read `$order['special_requests']`, but fb_orders has no such column.
 *      Instructions are captured per line, on fb_order_items.special_instructions.
 *      The lookup therefore always yielded null and never matched.
 *   2. It matched the literal substring 'allerg', ignoring the allergy_keywords
 *      table entirely — so "no peanuts please" or "severe shellfish reaction"
 *      passed through as a NORMAL ticket.
 *
 * Matching is deliberately substring-based rather than word-boundary: kitchen
 * notes are typed fast on a touchscreen and "peanuts", "peanut-free" and
 * "NOPEANUT" must all trip the alert. That over-matches occasionally — "nut"
 * fires on "doughnut" — which is the correct direction to be wrong in.
 */
final class AllergyDetectionService
{
    /** @var array<int, array{keyword: string, severity: string}>|null */
    private static ?array $keywords = null;

    /**
     * Keywords, loaded once per request.
     *
     * @return array<int, array{keyword: string, severity: string}>
     */
    private function keywords(): array
    {
        if (self::$keywords !== null) {
            return self::$keywords;
        }

        $rows = DB::select(
            'SELECT keyword, severity FROM allergy_keywords WHERE is_active = 1'
        );

        return self::$keywords = array_map(
            static fn (array $r): array => [
                'keyword'  => strtolower((string) $r['keyword']),
                'severity' => (string) $r['severity'],
            ],
            $rows
        );
    }

    /**
     * Scan one instruction string.
     *
     * @return array<int, array{keyword: string, severity: string}> Matches found.
     */
    public function scan(?string $instructions): array
    {
        if ($instructions === null || trim($instructions) === '') {
            return [];
        }

        $haystack = strtolower($instructions);
        $found    = [];

        foreach ($this->keywords() as $entry) {
            if (str_contains($haystack, $entry['keyword'])) {
                $found[] = $entry;
            }
        }

        return $found;
    }

    /**
     * Scan every line of an order.
     *
     * @param array<int, array<string, mixed>> $lines
     * @return array{
     *   has_allergy: bool, severity: ?string,
     *   matches: array<int, array{order_item_id: int, item: string, keyword: string, severity: string}>
     * }
     */
    public function scanOrder(array $lines): array
    {
        $matches  = [];
        $critical = false;

        foreach ($lines as $line) {
            foreach ($this->scan($line['special_instructions'] ?? null) as $hit) {
                $matches[] = [
                    'order_item_id' => (int) ($line['id'] ?? 0),
                    'item'          => (string) ($line['menu_item_name'] ?? ''),
                    'keyword'       => $hit['keyword'],
                    'severity'      => $hit['severity'],
                ];

                if ($hit['severity'] === 'CRITICAL') {
                    $critical = true;
                }
            }
        }

        return [
            'has_allergy' => $matches !== [],
            'severity'    => $matches === [] ? null : ($critical ? 'CRITICAL' : 'HIGH'),
            'matches'     => $matches,
        ];
    }

    /**
     * Record alerts against a ticket so the kitchen has to acknowledge them and
     * the acknowledgement is auditable.
     *
     * @param array<int, array{order_item_id: int, item: string, keyword: string, severity: string}> $matches
     */
    public function raise(int $ticketId, array $matches): void
    {
        foreach ($matches as $match) {
            DB::insert('kds_allergy_alerts', [
                'kds_ticket_id'    => $ticketId,
                'fb_order_item_id' => $match['order_item_id'] ?: null,
                'detected_keyword' => $match['keyword'],
                'severity'         => $match['severity'],
                'alert_status'     => 'ACTIVE',
                // A CRITICAL hit goes to the manager as well as the line. The
                // spec calls for an SMS; that is a notification job, and this
                // flag is what the job will pick up.
                'escalated_to_manager' => $match['severity'] === 'CRITICAL' ? 1 : 0,
            ]);
        }
    }

    /**
     * Active alerts, for the KDS overlay.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function active(?int $stationId = null): array
    {
        $filter   = '';
        $bindings = [];

        if ($stationId !== null) {
            $filter     = ' AND t.station_id = ?';
            $bindings[] = $stationId;
        }

        return DB::select(
            "SELECT a.*, t.ticket_number, t.station_id, t.table_number, t.room_number,
                    s.name AS station_name, i.item_name
               FROM kds_allergy_alerts a
               JOIN kds_tickets t   ON t.id = a.kds_ticket_id
               JOIN kds_stations s  ON s.id = t.station_id
               LEFT JOIN fb_order_items i ON i.id = a.fb_order_item_id
              WHERE a.alert_status = 'ACTIVE'{$filter}
              ORDER BY a.created_at DESC",
            $bindings
        );
    }
}
