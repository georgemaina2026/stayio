<?php

declare(strict_types=1);

namespace Stayio\Services\ChannelManager;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;
use Stayio\Services\ReservationService;
use Throwable;

/**
 * OTA channel management: room-type mappings, availability push, booking import.
 *
 * Deliberately split so the parsing and the transport are separate concerns.
 * `receive()` takes an already-decoded booking and stores it verbatim in
 * ota_reservations; `import()` maps it onto the property's own room types and
 * creates the reservation. Nothing is discarded on a mapping failure — the raw
 * payload stays, the row is marked FAILED with a reason, and it can be replayed
 * once the mapping is corrected rather than asking the channel to resend.
 *
 * The HTTP calls to each channel are not implemented here: Booking.com, Expedia
 * and Agoda each need credentials and certification before anything can be sent,
 * and a fabricated client would be worse than an explicit gap. What is built is
 * everything on this side of that boundary, so wiring a channel up is writing
 * one push method.
 */
final class OTAService
{
    public function __construct(
        private readonly ReservationService $reservations = new ReservationService(),
    ) {
    }

    /**
     * Room-type and rate-plan mappings per channel.
     *
     * @return array<int, array<string, mixed>>
     */
    public function mappings(): array
    {
        return DB::select(
            'SELECT m.*, rt.code AS room_type_code, rt.name AS room_type_name,
                    rp.code AS rate_plan_code
               FROM ota_mappings m
               JOIN room_types rt      ON rt.id = m.internal_room_type_id
               LEFT JOIN rate_plans rp ON rp.id = m.internal_rate_plan_id
              ORDER BY m.ota_name, rt.code'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveMapping(array $data, int $userId): array
    {
        DB::statement(
            'INSERT INTO ota_mappings
                (ota_name, ota_room_id, internal_room_type_id, internal_rate_plan_id, is_active)
             VALUES (?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE
                internal_room_type_id = VALUES(internal_room_type_id),
                internal_rate_plan_id = VALUES(internal_rate_plan_id),
                is_active = 1',
            [
                $data['ota_name'],
                $data['ota_room_id'],
                (int) $data['internal_room_type_id'],
                isset($data['internal_rate_plan_id']) ? (int) $data['internal_rate_plan_id'] : null,
            ]
        );

        AuditLog::record($userId, 'OTA_MAPPING_SAVED', null, null, null, $data);

        return $this->mappings();
    }

    /**
     * What would be pushed to a channel for the next `$days` nights.
     *
     * Exposed as a readable payload rather than sent, so the mapping can be
     * checked against what the channel will actually receive before anyone
     * turns the connection on.
     *
     * @return array<int, array<string, mixed>>
     */
    public function availabilityPayload(string $otaName, int $days = 30): array
    {
        $from = SystemConfig::businessDate();

        return DB::select(
            'SELECT m.ota_room_id,
                    rt.code AS room_type_code,
                    ac.control_date,
                    GREATEST(ac.total_rooms - ac.sold_rooms, 0) AS available,
                    ac.stop_sell,
                    ROUND(COALESCE(ac.rate_override, COALESCE(rp.base_rate, rt.base_rate)), 2) AS rate,
                    COALESCE(ac.min_stay_override, rp.min_stay, 1) AS min_stay
               FROM ota_mappings m
               JOIN room_types rt ON rt.id = m.internal_room_type_id
               JOIN availability_controls ac ON ac.room_type_id = rt.id
               LEFT JOIN rate_plans rp ON rp.id = m.internal_rate_plan_id
              WHERE m.ota_name = ? AND m.is_active = 1
                AND ac.control_date >= ?
                AND ac.control_date < DATE_ADD(?, INTERVAL ? DAY)
              ORDER BY m.ota_room_id, ac.control_date',
            [$otaName, $from, $from, $days]
        );
    }

    /**
     * Accept a booking from a channel and queue it for import.
     *
     * Stored before any mapping is attempted, so a payload that cannot be
     * understood is still preserved.
     *
     * @param array<string, mixed> $payload
     */
    public function receive(string $otaName, string $reference, array $payload): array
    {
        $existing = DB::selectOne(
            'SELECT * FROM ota_reservations WHERE ota_reference = ?',
            [$reference]
        );

        if ($existing !== null) {
            // Channels re-send. Treating a duplicate as success rather than an
            // error is what stops a retry storm.
            return $existing;
        }

        $id = DB::insert('ota_reservations', [
            'ota_name'      => $otaName,
            'ota_reference' => $reference,
            'raw_payload'   => json_encode($payload),
            'status'        => 'PENDING',
        ]);

        return DB::selectOne('SELECT * FROM ota_reservations WHERE id = ?', [$id]) ?? [];
    }

    /**
     * Import one pending booking into the property's own reservations.
     *
     * @return array<string, mixed>
     */
    public function import(int $otaReservationId, int $userId): array
    {
        $row = DB::selectOne('SELECT * FROM ota_reservations WHERE id = ?', [$otaReservationId]);

        if ($row === null) {
            throw HttpException::notFound('OTA reservation ' . $otaReservationId);
        }

        if ($row['status'] === 'IMPORTED') {
            throw HttpException::conflict('That booking has already been imported.');
        }

        $payload = json_decode((string) $row['raw_payload'], true);

        if (!is_array($payload)) {
            $this->markFailed($otaReservationId, 'The stored payload is not valid JSON.');

            throw HttpException::conflict('The stored payload could not be read.');
        }

        try {
            $mapping = DB::selectOne(
                'SELECT * FROM ota_mappings
                  WHERE ota_name = ? AND ota_room_id = ? AND is_active = 1',
                [$row['ota_name'], (string) ($payload['room_id'] ?? '')]
            );

            if ($mapping === null) {
                throw new HttpException(sprintf(
                    'No mapping for %s room "%s". Add the mapping and retry.',
                    $row['ota_name'],
                    (string) ($payload['room_id'] ?? '?')
                ), 422);
            }

            $guest = $payload['guest'] ?? [];

            $reservation = $this->reservations->create([
                'guest'            => [
                    'first_name'  => $guest['first_name'] ?? 'Guest',
                    'last_name'   => $guest['last_name'] ?? $row['ota_reference'],
                    'email'       => $guest['email'] ?? null,
                    'phone'       => $guest['phone'] ?? null,
                    'nationality' => $guest['nationality'] ?? null,
                ],
                'check_in'         => $payload['check_in'],
                'check_out'        => $payload['check_out'],
                'booking_source'   => 'OTA',
                'ota_reference'    => $row['ota_reference'],
                'num_adults'       => (int) ($payload['adults'] ?? 1),
                'num_children'     => (int) ($payload['children'] ?? 0),
                'special_requests' => $payload['notes'] ?? null,
            ], [[
                'room_type_id' => (int) $mapping['internal_room_type_id'],
                'rate_plan_id' => $mapping['internal_rate_plan_id'] !== null
                    ? (int) $mapping['internal_rate_plan_id']
                    : null,
            ]], $userId);

            DB::update('ota_reservations', [
                'internal_reservation_id' => (int) $reservation['id'],
                'status'                  => 'IMPORTED',
                'imported_at'             => date('Y-m-d H:i:s'),
                'error_message'           => null,
            ], 'id = :where_id', ['where_id' => $otaReservationId]);

            AuditLog::record($userId, 'OTA_IMPORTED', 'reservation', (int) $reservation['id'], null, [
                'ota'       => $row['ota_name'],
                'reference' => $row['ota_reference'],
            ]);

            return $reservation;
        } catch (Throwable $e) {
            // The raw payload is kept and the reason recorded, so this can be
            // replayed after the mapping is fixed.
            $this->markFailed($otaReservationId, $e->getMessage());

            throw $e;
        }
    }

    private function markFailed(int $id, string $reason): void
    {
        DB::update('ota_reservations', [
            'status'        => 'FAILED',
            'error_message' => substr($reason, 0, 1000),
        ], 'id = :where_id', ['where_id' => $id]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function inbox(?string $status = null): array
    {
        $where    = '';
        $bindings = [];

        if ($status !== null && $status !== '') {
            $where      = ' WHERE o.status = ?';
            $bindings[] = $status;
        }

        return DB::select(
            'SELECT o.*, r.reservation_code
               FROM ota_reservations o
               LEFT JOIN reservations r ON r.id = o.internal_reservation_id'
            . $where
            . ' ORDER BY o.id DESC LIMIT 200',
            $bindings
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $rows = DB::select(
            'SELECT ota_name,
                    SUM(status = "PENDING")  AS pending,
                    SUM(status = "IMPORTED") AS imported,
                    SUM(status = "FAILED")   AS failed,
                    MAX(imported_at)         AS last_import
               FROM ota_reservations GROUP BY ota_name'
        );

        return [
            'channels' => $rows,
            'mapped'   => DB::selectOne(
                'SELECT COUNT(*) AS total FROM ota_mappings WHERE is_active = 1'
            )['total'] ?? 0,
        ];
    }
}
