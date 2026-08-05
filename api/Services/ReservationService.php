<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\Guest;
use Stayio\Models\Reservation;
use Stayio\Models\Room;
use Stayio\Models\SystemConfig;
use Stayio\Services\Rooms\AvailabilityService;

/**
 * The reservation lifecycle: book, assign, check in, check out, cancel.
 *
 * Every method that touches inventory or money runs inside a transaction, and
 * takes row locks in a consistent order — availability first, then rooms — so
 * two clerks selling the last room cannot both succeed.
 */
final class ReservationService
{
    public function __construct(
        private readonly AvailabilityService $availability = new AvailabilityService(),
        private readonly FolioService $folios = new FolioService(),
        private readonly RoomStatusService $rooms = new RoomStatusService(),
    ) {
    }

    /**
     * Create a booking.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{room_type_id:int, rate_plan_id?:int, room_id?:int, adults?:int, children?:int}> $rooms
     * @return array<string, mixed> The created reservation.
     */
    public function create(array $data, array $rooms, int $userId): array
    {
        if ($rooms === []) {
            throw new HttpException('A reservation needs at least one room.', 422);
        }

        $checkIn  = (string) $data['check_in'];
        $checkOut = (string) $data['check_out'];

        $this->availability->nights($checkIn, $checkOut);
        $this->availability->ensureInventory($checkIn, $checkOut);

        return DB::transaction(function () use ($data, $rooms, $checkIn, $checkOut, $userId): array {
            $guestId = $this->resolveGuest($data);

            // Lock the inventory rows for every type being sold before checking
            // them, so a concurrent booking cannot slip in between the check
            // and the decrement.
            $typeIds = array_values(array_unique(array_map(
                static fn (array $r): int => (int) $r['room_type_id'],
                $rooms
            )));

            $placeholders = implode(',', array_fill(0, count($typeIds), '?'));

            DB::select(
                "SELECT id FROM availability_controls
                  WHERE room_type_id IN ({$placeholders})
                    AND control_date >= ? AND control_date < ?
                  FOR UPDATE",
                array_merge($typeIds, [$checkIn, $checkOut])
            );

            $needed = array_count_values(array_map(
                static fn (array $r): int => (int) $r['room_type_id'],
                $rooms
            ));

            foreach ($needed as $typeId => $count) {
                $check = $this->availability->check((int) $typeId, $checkIn, $checkOut, $count);

                if (!$check['available']) {
                    throw HttpException::conflict(
                        'Not available: ' . implode('; ', $check['blocked'])
                    );
                }
            }

            $code = Reservation::nextCode();
            $total = 0.0;

            $reservationId = Reservation::create([
                'reservation_code'    => $code,
                'guest_id'            => $guestId,
                'booking_source'      => $data['booking_source'] ?? 'DIRECT',
                'ota_reference'       => $data['ota_reference'] ?? null,
                'status'              => $data['status'] ?? 'CONFIRMED',
                'check_in'            => $checkIn,
                'check_out'           => $checkOut,
                'num_adults'          => (int) ($data['num_adults'] ?? 1),
                'num_children'        => (int) ($data['num_children'] ?? 0),
                'deposit_amount'      => (float) ($data['deposit_amount'] ?? 0),
                'special_requests'    => $data['special_requests'] ?? null,
                'cancellation_policy' => $data['cancellation_policy'] ?? null,
                'created_by'          => $userId,
            ]);

            $nights = $this->availability->nights($checkIn, $checkOut);

            foreach ($rooms as $room) {
                $typeId = (int) $room['room_type_id'];
                $planId = isset($room['rate_plan_id']) ? (int) $room['rate_plan_id'] : null;

                // Rate is snapshotted now. The guest is owed the price they
                // were quoted even if the plan is repriced tomorrow.
                $rate = $planId !== null
                    ? $this->availability->resolveRate($planId)
                    : (float) (DB::selectOne(
                        'SELECT base_rate FROM room_types WHERE id = ?',
                        [$typeId]
                    )['base_rate'] ?? 0);

                DB::insert('reservation_rooms', [
                    'reservation_id' => $reservationId,
                    'room_id'        => $room['room_id'] ?? null,
                    'room_type_id'   => $typeId,
                    'rate_plan_id'   => $planId,
                    'room_rate'      => $rate,
                    'adults'         => (int) ($room['adults'] ?? 1),
                    'children'       => (int) ($room['children'] ?? 0),
                ]);

                $this->availability->adjustSold($typeId, $checkIn, $checkOut, 1);

                $total += $rate * $nights;
            }

            Reservation::updateById($reservationId, ['total_amount' => round($total, 2)]);

            AuditLog::record($userId, 'RESERVATION_CREATED', 'reservation', $reservationId, null, [
                'code'  => $code,
                'total' => round($total, 2),
            ]);

            return Reservation::detail($reservationId) ?? [];
        });
    }

    /**
     * Find or create the guest a booking belongs to.
     *
     * A returning guest presenting the same identity document is matched rather
     * than duplicated — otherwise stay history fragments across records and VIP
     * status is lost.
     *
     * @param array<string, mixed> $data
     */
    private function resolveGuest(array $data): int
    {
        if (!empty($data['guest_id'])) {
            Guest::findOrFail((int) $data['guest_id']);

            return (int) $data['guest_id'];
        }

        $guest = $data['guest'] ?? null;

        if (!is_array($guest) || empty($guest['first_name']) || empty($guest['last_name'])) {
            throw new HttpException('Provide guest_id, or a guest with a first and last name.', 422);
        }

        $existing = Guest::findByDocument($guest['id_type'] ?? null, $guest['id_number'] ?? null);

        if ($existing !== null) {
            return (int) $existing['id'];
        }

        return Guest::create($guest);
    }

    /**
     * Assign a physical room to a reservation line.
     *
     * @return array<string, mixed> The updated reservation.
     */
    public function assignRoom(int $reservationId, int $reservationRoomId, int $roomId, int $userId): array
    {
        return DB::transaction(function () use ($reservationId, $reservationRoomId, $roomId, $userId): array {
            $reservation = Reservation::findOrFail($reservationId);

            $line = DB::selectOne(
                'SELECT * FROM reservation_rooms WHERE id = ? AND reservation_id = ?',
                [$reservationRoomId, $reservationId]
            );

            if ($line === null) {
                throw HttpException::notFound('Reservation room ' . $reservationRoomId);
            }

            $room = DB::selectOne('SELECT * FROM rooms WHERE id = ? FOR UPDATE', [$roomId]);

            if ($room === null) {
                throw HttpException::notFound('Room ' . $roomId);
            }

            if ((int) $room['room_type_id'] !== (int) $line['room_type_id']) {
                throw HttpException::conflict(
                    'Room ' . $room['room_number'] . ' is not the room type that was sold.'
                );
            }

            if (in_array($room['status'], ['OOO', 'MAINTENANCE'], true)) {
                throw HttpException::conflict(
                    'Room ' . $room['room_number'] . ' is out of service.'
                );
            }

            // Re-check the clash inside the lock: assignableRooms may have been
            // read seconds ago by another clerk looking at the same room.
            $clash = DB::selectOne(
                "SELECT res.reservation_code
                   FROM reservation_rooms rr
                   JOIN reservations res ON res.id = rr.reservation_id
                  WHERE rr.room_id = ?
                    AND rr.id <> ?
                    AND res.status IN ('TENTATIVE','CONFIRMED','CHECKED_IN')
                    AND res.check_in  < ?
                    AND res.check_out > ?
                  LIMIT 1",
                [$roomId, $reservationRoomId, $reservation['check_out'], $reservation['check_in']]
            );

            if ($clash !== null) {
                throw HttpException::conflict(
                    'Room ' . $room['room_number'] . ' is already held by '
                    . $clash['reservation_code'] . ' for those dates.'
                );
            }

            DB::update('reservation_rooms', ['room_id' => $roomId], 'id = :where_id', [
                'where_id' => $reservationRoomId,
            ]);

            AuditLog::record($userId, 'RESERVATION_ROOM_ASSIGNED', 'reservation', $reservationId, null, [
                'room' => $room['room_number'],
            ]);

            return Reservation::detail($reservationId) ?? [];
        });
    }

    /**
     * Check a guest in: occupy the rooms and open the folio.
     *
     * @return array<string, mixed>
     */
    public function checkIn(int $reservationId, int $userId): array
    {
        return DB::transaction(function () use ($reservationId, $userId): array {
            $reservation = DB::selectOne(
                'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                [$reservationId]
            );

            if ($reservation === null) {
                throw HttpException::notFound('Reservation ' . $reservationId);
            }

            if ($reservation['status'] === 'CHECKED_IN') {
                throw HttpException::conflict('That guest is already checked in.');
            }

            if (!in_array($reservation['status'], ['CONFIRMED', 'TENTATIVE'], true)) {
                throw HttpException::conflict(
                    'A ' . strtolower((string) $reservation['status']) . ' reservation cannot be checked in.'
                );
            }

            $businessDate = SystemConfig::businessDate();

            // Arriving early is a decision for the desk, not an error, but
            // arriving after departure is nonsense.
            if ($businessDate >= $reservation['check_out']) {
                throw HttpException::conflict(
                    'The departure date has already passed. Amend the dates first.'
                );
            }

            $lines = DB::select(
                'SELECT * FROM reservation_rooms WHERE reservation_id = ?',
                [$reservationId]
            );

            $unassigned = array_filter($lines, static fn (array $l): bool => $l['room_id'] === null);

            if ($unassigned !== []) {
                throw HttpException::conflict(
                    'Assign a room to every line before checking in ('
                    . count($unassigned) . ' still unassigned).'
                );
            }

            foreach ($lines as $line) {
                $room = DB::selectOne('SELECT * FROM rooms WHERE id = ? FOR UPDATE', [(int) $line['room_id']]);

                if ($room === null) {
                    continue;
                }

                if ($room['status'] === 'OCCUPIED') {
                    throw HttpException::conflict(
                        'Room ' . $room['room_number'] . ' is still occupied.'
                    );
                }

                if (in_array($room['status'], ['OOO', 'MAINTENANCE'], true)) {
                    throw HttpException::conflict(
                        'Room ' . $room['room_number'] . ' is out of service.'
                    );
                }

                $this->rooms->occupyOnCheckIn((int) $line['room_id']);
            }

            Reservation::updateById($reservationId, [
                'status'        => 'CHECKED_IN',
                'checked_in_at' => date('Y-m-d H:i:s'),
            ]);

            $folio = $this->folios->openForReservation(
                $reservationId,
                (int) $reservation['guest_id']
            );

            AuditLog::record($userId, 'RESERVATION_CHECKED_IN', 'reservation', $reservationId, null, [
                'folio' => $folio['folio_number'] ?? null,
            ]);

            // Government reporting is queued, never sent inline. A guest at the
            // desk must not wait on an external endpoint, and a failure here
            // must not fail the check-in — so this only writes a row, and the
            // ITIMS worker transmits it afterwards with its own retry policy.
            try {
                (new ITIMSService())->queueArrival($reservationId, $userId);
            } catch (\Throwable $e) {
                error_log('[stayio] ITIMS queue failed for reservation '
                    . $reservationId . ': ' . $e->getMessage());
            }

            return Reservation::detail($reservationId) ?? [];
        });
    }

    /**
     * Check a guest out.
     *
     * Refuses while the folio still has a balance, unless explicitly allowed —
     * a departure with money outstanding is a decision someone has to take
     * deliberately, not a side effect.
     *
     * @return array<string, mixed>
     */
    public function checkOut(int $reservationId, int $userId, bool $allowOutstanding = false): array
    {
        return DB::transaction(function () use ($reservationId, $userId, $allowOutstanding): array {
            $reservation = DB::selectOne(
                'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                [$reservationId]
            );

            if ($reservation === null) {
                throw HttpException::notFound('Reservation ' . $reservationId);
            }

            if ($reservation['status'] !== 'CHECKED_IN') {
                throw HttpException::conflict('Only an in-house guest can be checked out.');
            }

            $folio = DB::selectOne(
                "SELECT * FROM folios WHERE reservation_id = ? AND status = 'OPEN' FOR UPDATE",
                [$reservationId]
            );

            if ($folio !== null && abs((float) $folio['balance']) > 0.01 && !$allowOutstanding) {
                throw HttpException::conflict(sprintf(
                    'Folio %s has an outstanding balance of %s %s. Settle it, or check out with an open balance.',
                    $folio['folio_number'],
                    SystemConfig::currency(),
                    number_format((float) $folio['balance'], 2)
                ));
            }

            foreach (DB::select('SELECT room_id FROM reservation_rooms WHERE reservation_id = ?', [$reservationId]) as $line) {
                if ($line['room_id'] !== null) {
                    $this->rooms->releaseOnCheckOut((int) $line['room_id']);
                }
            }

            Reservation::updateById($reservationId, [
                'status'         => 'CHECKED_OUT',
                'checked_out_at' => date('Y-m-d H:i:s'),
            ]);

            // A settled folio closes with the stay. One still carrying a
            // balance stays open so the debt remains visible and collectable.
            if ($folio !== null && abs((float) $folio['balance']) <= 0.01) {
                DB::update('folios', [
                    'status'    => 'CLOSED',
                    'closed_at' => date('Y-m-d H:i:s'),
                ], 'id = :where_id', ['where_id' => (int) $folio['id']]);
            }

            AuditLog::record($userId, 'RESERVATION_CHECKED_OUT', 'reservation', $reservationId, null, [
                'balance_at_checkout' => $folio['balance'] ?? 0,
                'forced'              => $allowOutstanding,
            ]);

            return Reservation::detail($reservationId) ?? [];
        });
    }

    /**
     * Cancel a reservation and give its inventory back.
     *
     * @return array<string, mixed>
     */
    public function cancel(int $reservationId, string $reason, int $userId): array
    {
        return DB::transaction(function () use ($reservationId, $reason, $userId): array {
            $reservation = DB::selectOne(
                'SELECT * FROM reservations WHERE id = ? FOR UPDATE',
                [$reservationId]
            );

            if ($reservation === null) {
                throw HttpException::notFound('Reservation ' . $reservationId);
            }

            if ($reservation['status'] === 'CHECKED_IN') {
                throw HttpException::conflict(
                    'The guest is in house. Check them out rather than cancelling.'
                );
            }

            if (in_array($reservation['status'], ['CANCELLED', 'CHECKED_OUT'], true)) {
                throw HttpException::conflict('That reservation is already closed.');
            }

            // Release the nights this booking was holding.
            foreach (DB::select(
                'SELECT room_type_id FROM reservation_rooms WHERE reservation_id = ?',
                [$reservationId]
            ) as $line) {
                $this->availability->adjustSold(
                    (int) $line['room_type_id'],
                    (string) $reservation['check_in'],
                    (string) $reservation['check_out'],
                    -1
                );
            }

            Reservation::updateById($reservationId, [
                'status'              => 'CANCELLED',
                'cancelled_at'        => date('Y-m-d H:i:s'),
                'cancellation_reason' => $reason,
            ]);

            AuditLog::record($userId, 'RESERVATION_CANCELLED', 'reservation', $reservationId, null, [
                'reason' => $reason,
            ]);

            return Reservation::detail($reservationId) ?? [];
        });
    }
}
