<?php

declare(strict_types=1);

namespace Stayio\Services\KDS;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\KDS\KDSAuditLog;
use Stayio\Models\KDS\KDSTicket;
use Stayio\Models\KDS\KDSTicketItem;

/**
 * The KDS state machine.
 *
 * Seven of the ten routes are transitions on these two tables, and item state
 * rolls up into ticket state. Keeping the legal moves in one table is the only
 * way that rule stays consistent.
 */
final class TicketStateService
{
    /**
     * Legal ticket transitions: current status => status it may move to.
     *
     * SERVED -> READY is the recall path: expo pulled a ticket back because the
     * food never left the pass.
     */
    private const TICKET_TRANSITIONS = [
        'start'  => ['NEW' => 'PREPARING'],
        'ready'  => ['NEW' => 'READY', 'PREPARING' => 'READY'],
        'bump'   => ['READY' => 'SERVED'],
        'recall' => ['SERVED' => 'READY'],
    ];

    private const ITEM_TRANSITIONS = [
        'start' => ['PENDING' => 'PREPARING'],
        'ready' => ['PENDING' => 'READY', 'PREPARING' => 'READY'],
        'void'  => ['PENDING' => 'VOIDED', 'PREPARING' => 'VOIDED', 'READY' => 'VOIDED'],
    ];

    /** Timestamp column stamped when a ticket enters a status. */
    private const TICKET_STAMPS = [
        'PREPARING' => 'started_at',
        'READY'     => 'ready_at',
        'SERVED'    => 'served_at',
    ];

    private const ITEM_STAMPS = [
        'PREPARING' => 'started_at',
        'READY'     => 'ready_at',
    ];

    private const TICKET_AUDIT = [
        'start'  => 'STARTED',
        'ready'  => 'ALL_READY',
        'bump'   => 'BUMPED',
        'recall' => 'RECALL',
    ];

    /**
     * Apply a ticket-level transition.
     *
     * @param string $action start|ready|bump|recall
     * @return array<string, mixed> The ticket after the move, items included.
     */
    public function transitionTicket(int $ticketId, string $action, string $actor): array
    {
        return DB::transaction(function () use ($ticketId, $action, $actor): array {
            $ticket = $this->lockTicket($ticketId);
            $from   = (string) $ticket['status'];
            $to     = self::TICKET_TRANSITIONS[$action][$from] ?? null;

            if ($to === null) {
                throw HttpException::conflict(
                    sprintf("Cannot %s a ticket that is %s", $action, $from)
                );
            }

            $values = ['status' => $to];

            if ($action === 'recall') {
                // Undo the bump so elapsed time keeps counting from the pass.
                $values['served_at'] = null;
            } elseif (isset(self::TICKET_STAMPS[$to])) {
                $values[self::TICKET_STAMPS[$to]] = date('Y-m-d H:i:s');
            }

            KDSTicket::updateById($ticketId, $values);
            $this->cascadeToItems($ticketId, $action);

            KDSAuditLog::record($ticketId, self::TICKET_AUDIT[$action], $actor, $from, $to);
            $this->syncOrderStatus((int) $ticket['fb_order_id']);

            return KDSTicket::withItems($ticketId) ?? [];
        });
    }

    /**
     * Apply an item-level transition, then roll the result up to the ticket.
     *
     * @param string $action start|ready|void
     * @return array<string, mixed> The parent ticket after the move.
     */
    public function transitionItem(int $itemId, string $action, string $actor): array
    {
        return DB::transaction(function () use ($itemId, $action, $actor): array {
            $item = DB::selectOne(
                'SELECT * FROM kds_ticket_items WHERE id = ? FOR UPDATE',
                [$itemId]
            );

            if ($item === null) {
                throw HttpException::notFound('Ticket item ' . $itemId);
            }

            $ticketId = (int) $item['kds_ticket_id'];
            $from     = (string) $item['status'];
            $to       = self::ITEM_TRANSITIONS[$action][$from] ?? null;

            if ($to === null) {
                throw HttpException::conflict(
                    sprintf("Cannot %s an item that is %s", $action, $from)
                );
            }

            $values = ['status' => $to];

            if (isset(self::ITEM_STAMPS[$to])) {
                $values[self::ITEM_STAMPS[$to]] = date('Y-m-d H:i:s');
            }

            KDSTicketItem::updateById($itemId, $values);

            KDSAuditLog::record(
                $ticketId,
                $action === 'void' ? 'VOIDED' : ($action === 'start' ? 'ITEM_STARTED' : 'ITEM_READY'),
                $actor,
                $from,
                $to
            );

            $this->rollUp($ticketId, $actor);

            return KDSTicket::withItems($ticketId) ?? [];
        });
    }

    /**
     * Derive ticket status from its items after an item moves.
     *
     * - first item started  -> ticket PREPARING
     * - every item ready    -> ticket READY
     * - every item voided   -> ticket VOIDED
     */
    private function rollUp(int $ticketId, string $actor): void
    {
        $ticket = KDSTicket::find($ticketId);

        if ($ticket === null || in_array($ticket['status'], ['SERVED', 'VOIDED'], true)) {
            return;
        }

        $from  = (string) $ticket['status'];
        $tally = KDSTicketItem::statusTally($ticketId);
        $now   = date('Y-m-d H:i:s');

        if ($tally['total'] === 0) {
            KDSTicket::updateById($ticketId, ['status' => 'VOIDED']);
            KDSAuditLog::record($ticketId, 'VOIDED', $actor, $from, 'VOIDED');

            return;
        }

        if ($tally['ready'] === $tally['total'] && $from !== 'READY') {
            KDSTicket::updateById($ticketId, ['status' => 'READY', 'ready_at' => $now]);
            KDSAuditLog::record($ticketId, 'ALL_READY', $actor, $from, 'READY');

            return;
        }

        if ($from === 'NEW' && ($tally['preparing'] > 0 || $tally['ready'] > 0)) {
            KDSTicket::updateById($ticketId, ['status' => 'PREPARING', 'started_at' => $now]);
            KDSAuditLog::record($ticketId, 'STARTED', $actor, $from, 'PREPARING');
        }
    }

    /**
     * A ticket-level action implies the same for its outstanding items —
     * a chef hitting READY on the ticket should not leave items PENDING.
     */
    private function cascadeToItems(int $ticketId, string $action): void
    {
        $now = date('Y-m-d H:i:s');

        if ($action === 'start') {
            DB::statement(
                "UPDATE kds_ticket_items
                 SET status = 'PREPARING', started_at = COALESCE(started_at, ?)
                 WHERE kds_ticket_id = ? AND status = 'PENDING'",
                [$now, $ticketId]
            );
        } elseif ($action === 'ready') {
            DB::statement(
                "UPDATE kds_ticket_items
                 SET status = 'READY',
                     started_at = COALESCE(started_at, ?),
                     ready_at   = COALESCE(ready_at, ?)
                 WHERE kds_ticket_id = ? AND status IN ('PENDING','PREPARING')",
                [$now, $now, $ticketId]
            );
        } elseif ($action === 'bump') {
            DB::statement(
                "UPDATE kds_ticket_items
                 SET status = 'SERVED'
                 WHERE kds_ticket_id = ? AND status = 'READY'",
                [$ticketId]
            );
        } elseif ($action === 'recall') {
            DB::statement(
                "UPDATE kds_ticket_items
                 SET status = 'READY'
                 WHERE kds_ticket_id = ? AND status = 'SERVED'",
                [$ticketId]
            );
        }
    }

    /**
     * An F&B order is only as advanced as its slowest station: it goes READY
     * when every ticket is ready, SERVED when every ticket is bumped.
     */
    private function syncOrderStatus(int $orderId): void
    {
        $row = DB::selectOne(
            "SELECT
                 COUNT(*)                                           AS total,
                 SUM(CASE WHEN status = 'READY'  THEN 1 ELSE 0 END) AS ready,
                 SUM(CASE WHEN status = 'SERVED' THEN 1 ELSE 0 END) AS served
             FROM kds_tickets
             WHERE fb_order_id = ? AND status <> 'VOIDED'",
            [$orderId]
        );

        $total = (int) ($row['total'] ?? 0);

        if ($total === 0) {
            return;
        }

        if ((int) $row['served'] === $total) {
            $status = 'SERVED';
        } elseif ((int) $row['served'] + (int) $row['ready'] === $total) {
            $status = 'READY';
        } else {
            $status = 'PREPARING';
        }

        DB::statement(
            'UPDATE fb_orders SET status = ? WHERE id = ? AND status <> ?',
            [$status, $orderId, $status]
        );
    }

    /**
     * SELECT ... FOR UPDATE: two expo screens bumping the same ticket at once
     * would otherwise both read READY and both write SERVED.
     */
    private function lockTicket(int $ticketId): array
    {
        $ticket = DB::selectOne('SELECT * FROM kds_tickets WHERE id = ? FOR UPDATE', [$ticketId]);

        if ($ticket === null) {
            throw HttpException::notFound('Ticket ' . $ticketId);
        }

        return $ticket;
    }
}
