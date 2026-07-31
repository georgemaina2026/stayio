<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\Room;

/**
 * Room status transitions.
 *
 * Two status fields move independently and mean different things:
 *
 *   status               front office — can this room be sold?
 *   housekeeping_status  operations   — is this room clean?
 *
 * A room can be VACANT_DIRTY (sellable, needs servicing before arrival) or
 * OCCUPIED with housekeeping CLEAN (sold, already serviced). Collapsing the two
 * loses information the front desk and housekeeping both rely on, so they are
 * kept in step here rather than derived from one another.
 *
 * Two problems with the version this replaces:
 *   - The file was named 'RoomStatusService .php', with a literal space, so the
 *     PSR-4 autoloader could never resolve the class.
 *   - Its transition table routed through a 'CLEANING' front-office status, but
 *     the rooms.status ENUM has no such value — CLEANING exists only on
 *     housekeeping_status. Those transitions could never have fired.
 */
final class RoomStatusService
{
    /**
     * Transitions permitted from each front-office status.
     *
     * OCCUPIED is entered only by check-in and left only by check-out, both via
     * ReservationService — never by a direct status edit, or a room could be
     * released while a guest is still in it.
     */
    private const ALLOWED = [
        'VACANT_CLEAN' => ['VACANT_DIRTY', 'INSPECTED', 'OOO', 'MAINTENANCE'],
        'VACANT_DIRTY' => ['VACANT_CLEAN', 'INSPECTED', 'OOO', 'MAINTENANCE'],
        'INSPECTED'    => ['VACANT_CLEAN', 'VACANT_DIRTY', 'OOO', 'MAINTENANCE'],
        'OCCUPIED'     => ['VACANT_DIRTY', 'MAINTENANCE'],
        'OOO'          => ['VACANT_DIRTY', 'MAINTENANCE'],
        'MAINTENANCE'  => ['VACANT_DIRTY', 'OOO'],
    ];

    /**
     * Housekeeping status implied by a front-office status, where there is one.
     * A departure leaves a room dirty; passing inspection makes it clean.
     */
    private const IMPLIED_HOUSEKEEPING = [
        'VACANT_CLEAN' => 'CLEAN',
        'VACANT_DIRTY' => 'DIRTY',
        'INSPECTED'    => 'INSPECTED',
    ];

    /**
     * Change a room's front-office status.
     *
     * @return array<string, mixed> The updated room.
     */
    public function setStatus(
        int $roomId,
        string $status,
        ?int $userId,
        string $actorName,
        ?string $notes = null,
    ): array {
        if (!in_array($status, Room::STATUSES, true)) {
            throw new HttpException("'{$status}' is not a valid room status.", 422);
        }

        $room = Room::findOrFail($roomId);
        $from = (string) $room['status'];

        if ($from === $status) {
            // Not an error. Two terminals marking the same room clean should not
            // produce a failure; nothing changes, so report the current state.
            return Room::detail($roomId) ?? $room;
        }

        if (!in_array($status, self::ALLOWED[$from] ?? [], true)) {
            throw HttpException::conflict(
                "A room cannot move from {$from} to {$status}."
                . ($from === 'OCCUPIED' ? ' Check the guest out first.' : '')
            );
        }

        // Taking an occupied room out of service would strand the guest.
        if (in_array($status, ['OOO', 'MAINTENANCE'], true) && Room::hasInHouseGuest($roomId)) {
            throw HttpException::conflict(
                'This room has an in-house guest and cannot be taken out of service. '
                . 'Move the guest first.'
            );
        }

        return DB::transaction(function () use ($roomId, $room, $from, $status, $userId, $actorName, $notes): array {
            $values = ['status' => $status];

            if (isset(self::IMPLIED_HOUSEKEEPING[$status])) {
                $values['housekeeping_status'] = self::IMPLIED_HOUSEKEEPING[$status];
            }

            if ($notes !== null && $notes !== '') {
                $values['notes'] = $notes;
            }

            Room::updateById($roomId, $values);

            // The schema's trg_room_status_audit trigger also records this, but
            // with a NULL user_id: a trigger cannot see who is connected. This
            // row carries the actor.
            AuditLog::record(
                $userId,
                'ROOM_STATUS_CHANGE',
                'room',
                $roomId,
                [
                    'status'              => $from,
                    'housekeeping_status' => $room['housekeeping_status'],
                ],
                [
                    'status'              => $status,
                    'housekeeping_status' => $values['housekeeping_status'] ?? $room['housekeeping_status'],
                    'by'                  => $actorName,
                ]
            );

            return Room::detail($roomId) ?? [];
        });
    }

    /**
     * Change only the housekeeping status.
     *
     * Separate from setStatus because a room attendant marking a room clean must
     * not silently return an out-of-order room to sale.
     *
     * @return array<string, mixed>
     */
    public function setHousekeepingStatus(
        int $roomId,
        string $status,
        ?int $userId,
        string $actorName,
    ): array {
        if (!in_array($status, Room::HOUSEKEEPING_STATUSES, true)) {
            throw new HttpException("'{$status}' is not a valid housekeeping status.", 422);
        }

        $room = Room::findOrFail($roomId);
        $from = (string) $room['housekeeping_status'];

        return DB::transaction(function () use ($roomId, $room, $from, $status, $userId, $actorName): array {
            $values = ['housekeeping_status' => $status];

            // Servicing a vacant room also returns it to sale. An occupied room
            // stays occupied: cleaning it does not release it. An OOO or
            // maintenance room stays out of service until explicitly returned.
            if (in_array((string) $room['status'], ['VACANT_CLEAN', 'VACANT_DIRTY', 'INSPECTED'], true)) {
                if ($status === 'CLEAN' && $room['status'] === 'VACANT_DIRTY') {
                    $values['status'] = 'VACANT_CLEAN';
                } elseif ($status === 'INSPECTED') {
                    $values['status'] = 'INSPECTED';
                } elseif ($status === 'DIRTY') {
                    $values['status'] = 'VACANT_DIRTY';
                }
            }

            Room::updateById($roomId, $values);

            AuditLog::record(
                $userId,
                'ROOM_HK_STATUS_CHANGE',
                'room',
                $roomId,
                ['housekeeping_status' => $from],
                ['housekeeping_status' => $status, 'by' => $actorName]
            );

            return Room::detail($roomId) ?? [];
        });
    }

    /**
     * Mark a room vacant and dirty after a departure.
     *
     * Called by check-out rather than by a status edit, which is why it bypasses
     * ALLOWED — the reservation workflow is the authority for OCCUPIED.
     */
    public function releaseOnCheckOut(int $roomId): void
    {
        Room::updateById($roomId, [
            'status'              => 'VACANT_DIRTY',
            'housekeeping_status' => 'DIRTY',
        ]);
    }

    /**
     * Mark a room occupied on check-in. Bypasses ALLOWED for the same reason.
     */
    public function occupyOnCheckIn(int $roomId): void
    {
        Room::updateById($roomId, ['status' => 'OCCUPIED']);
    }
}
