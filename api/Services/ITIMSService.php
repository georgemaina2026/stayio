<?php

declare(strict_types=1);

namespace Stayio\Services;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;
use Throwable;

/**
 * ITIMS: guest registration reporting to the tourism authority.
 *
 * The governing rule is that **check-in is never blocked**. A guest standing at
 * the desk must not wait on a government endpoint, so `queueArrival()` only
 * writes a row and returns; transmission happens afterwards and independently.
 * A failure is retried with exponential backoff and stays visible in the sync
 * monitor rather than being lost.
 *
 * Mandatory fields are validated when the payload is built rather than at send
 * time, so a reservation missing a passport number is flagged while the guest is
 * still at the desk to provide it.
 */
final class ITIMSService
{
    /** Backoff in minutes, indexed by attempt. */
    private const BACKOFF = [1, 5, 15, 60, 240, 720];

    private const MAX_ATTEMPTS = 6;

    /**
     * @return array<string, mixed>|null
     */
    public function config(): ?array
    {
        $row = DB::selectOne('SELECT * FROM itims_config ORDER BY id LIMIT 1');

        if ($row === null) {
            return null;
        }

        // Secrets are never returned; only whether they are present.
        return [
            'id'            => (int) $row['id'],
            'api_endpoint'  => $row['api_endpoint'],
            'auth_type'     => $row['auth_type'],
            'property_code' => $row['property_code'],
            'is_active'     => (bool) $row['is_active'],
            'last_sync'     => $row['last_sync'],
            'has_api_key'   => !empty($row['api_key']),
            'has_secret'    => !empty($row['client_secret']),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveConfig(array $data, int $userId): array
    {
        $existing = DB::selectOne('SELECT id FROM itims_config ORDER BY id LIMIT 1');

        $values = [
            'api_endpoint'  => $data['api_endpoint'],
            'auth_type'     => $data['auth_type'] ?? 'API_KEY',
            'property_code' => $data['property_code'] ?? null,
            'is_active'     => !empty($data['is_active']) ? 1 : 0,
        ];

        // A blank credential means "leave it alone", so saving the form without
        // retyping the key does not wipe it.
        foreach (['api_key', 'client_id', 'client_secret'] as $secret) {
            if (!empty($data[$secret])) {
                $values[$secret] = $data[$secret];
            }
        }

        if ($existing === null) {
            DB::insert('itims_config', $values);
        } else {
            $assignments = [];
            $bindings    = [];

            foreach ($values as $column => $value) {
                $assignments[] = $column . ' = ?';
                $bindings[]    = $value;
            }

            $bindings[] = (int) $existing['id'];

            DB::statement(
                'UPDATE itims_config SET ' . implode(', ', $assignments) . ' WHERE id = ?',
                $bindings
            );
        }

        AuditLog::record($userId, 'ITIMS_CONFIG_SAVED', null, null, null, [
            'endpoint' => $data['api_endpoint'],
            'active'   => !empty($data['is_active']),
        ]);

        return $this->config() ?? [];
    }

    /**
     * Queue an arrival for reporting. Called from check-in; returns immediately.
     *
     * @return array<string, mixed> The queued row, or a note if reporting is off.
     */
    public function queueArrival(int $reservationId, int $userId): array
    {
        $config = DB::selectOne('SELECT * FROM itims_config ORDER BY id LIMIT 1');

        if ($config === null || !$config['is_active']) {
            return ['queued' => false, 'reason' => 'ITIMS reporting is not enabled.'];
        }

        $reservation = DB::selectOne(
            'SELECT r.*, g.* , r.id AS reservation_id, g.id AS guest_id
               FROM reservations r JOIN guests g ON g.id = r.guest_id
              WHERE r.id = ?',
            [$reservationId]
        );

        if ($reservation === null) {
            throw HttpException::notFound('Reservation ' . $reservationId);
        }

        $payload = $this->buildPayload($reservation);

        // Idempotent per reservation and payload type, so a re-check-in does not
        // report the same arrival twice.
        $existing = DB::selectOne(
            "SELECT id FROM itims_guest_logs
              WHERE reservation_id = ? AND payload_type = 'ARRIVAL'",
            [$reservationId]
        );

        if ($existing !== null) {
            return ['queued' => false, 'reason' => 'Already reported.', 'id' => (int) $existing['id']];
        }

        $id = DB::insert('itims_guest_logs', [
            'reservation_id' => $reservationId,
            'guest_id'       => (int) $reservation['guest_id'],
            'payload_type'   => 'ARRIVAL',
            'payload'        => json_encode($payload['data']),
            'sync_status'    => $payload['valid'] ? 'PENDING' : 'FAILED',
            'response_body'  => $payload['valid'] ? null : implode('; ', $payload['missing']),
            'next_retry_at'  => $payload['valid'] ? date('Y-m-d H:i:s') : null,
        ]);

        return [
            'queued'  => $payload['valid'],
            'id'      => $id,
            'missing' => $payload['missing'],
        ];
    }

    /**
     * Build the registration payload and check the mandatory fields.
     *
     * @param array<string, mixed> $reservation
     * @return array{data: array<string, mixed>, valid: bool, missing: array<int, string>}
     */
    public function buildPayload(array $reservation): array
    {
        $data = [
            'property_code'   => SystemConfig::get('property_code'),
            'reservation_ref' => $reservation['reservation_code'],
            'guest'           => [
                'first_name'    => $reservation['first_name'] ?? null,
                'last_name'     => $reservation['last_name'] ?? null,
                'nationality'   => $reservation['nationality'] ?? null,
                'id_type'       => $reservation['id_type'] ?? null,
                'id_number'     => $reservation['id_number'] ?? null,
                'date_of_birth' => $reservation['date_of_birth'] ?? null,
            ],
            'stay'            => [
                'arrival'   => $reservation['check_in'],
                'departure' => $reservation['check_out'],
                'adults'    => (int) ($reservation['num_adults'] ?? 1),
                'children'  => (int) ($reservation['num_children'] ?? 0),
            ],
            'submitted_at'    => date('c'),
        ];

        // These are what the authority rejects a submission for.
        $required = [
            'guest.first_name'  => $data['guest']['first_name'],
            'guest.last_name'   => $data['guest']['last_name'],
            'guest.nationality' => $data['guest']['nationality'],
            'guest.id_type'     => $data['guest']['id_type'],
            'guest.id_number'   => $data['guest']['id_number'],
        ];

        $missing = [];

        foreach ($required as $field => $value) {
            if ($value === null || $value === '') {
                $missing[] = $field;
            }
        }

        return ['data' => $data, 'valid' => $missing === [], 'missing' => $missing];
    }

    /**
     * Send everything currently due.
     *
     * Intended for the queue worker or a cron entry. Each row is attempted
     * independently so one bad payload does not stall the rest.
     *
     * @return array{attempted: int, sent: int, failed: int}
     */
    public function flush(int $limit = 50): array
    {
        $due = DB::select(
            "SELECT * FROM itims_guest_logs
              WHERE sync_status IN ('PENDING','FAILED')
                AND retry_count < ?
                AND (next_retry_at IS NULL OR next_retry_at <= NOW())
              ORDER BY id
              LIMIT " . max(1, min($limit, 200)),
            [self::MAX_ATTEMPTS]
        );

        $sent = 0;
        $failed = 0;

        foreach ($due as $row) {
            try {
                $this->send((int) $row['id']);
                $sent++;
            } catch (Throwable $e) {
                $failed++;
            }
        }

        if ($sent > 0) {
            DB::statement('UPDATE itims_config SET last_sync = NOW()');
        }

        return ['attempted' => count($due), 'sent' => $sent, 'failed' => $failed];
    }

    /**
     * Transmit one queued submission.
     *
     * The HTTP call is isolated in `transmit()`. Until real credentials and an
     * endpoint are in place that method refuses rather than pretending to
     * succeed — a fake acknowledgement in a compliance log would be worse than
     * an obvious gap.
     */
    public function send(int $logId): array
    {
        $row = DB::selectOne('SELECT * FROM itims_guest_logs WHERE id = ?', [$logId]);

        if ($row === null) {
            throw HttpException::notFound('ITIMS log ' . $logId);
        }

        $attempt = (int) $row['retry_count'] + 1;

        try {
            $response = $this->transmit(json_decode((string) $row['payload'], true) ?: []);

            DB::update('itims_guest_logs', [
                'sync_status'     => 'ACKNOWLEDGED',
                'response_status' => (string) $response['status'],
                'response_body'   => substr((string) $response['body'], 0, 2000),
                'retry_count'     => $attempt,
                'sent_at'         => date('Y-m-d H:i:s'),
                'next_retry_at'   => null,
            ], 'id = :where_id', ['where_id' => $logId]);

            return $response;
        } catch (Throwable $e) {
            $backoff = self::BACKOFF[min($attempt - 1, count(self::BACKOFF) - 1)];

            DB::update('itims_guest_logs', [
                'sync_status'     => $attempt >= self::MAX_ATTEMPTS ? 'FAILED' : 'PENDING',
                'response_status' => 'ERROR',
                'response_body'   => substr($e->getMessage(), 0, 2000),
                'retry_count'     => $attempt,
                'next_retry_at'   => date('Y-m-d H:i:s', time() + ($backoff * 60)),
            ], 'id = :where_id', ['where_id' => $logId]);

            throw $e;
        }
    }

    /**
     * The actual HTTP call.
     *
     * @param array<string, mixed> $payload
     * @return array{status: int, body: string}
     */
    private function transmit(array $payload): array
    {
        $config = DB::selectOne('SELECT * FROM itims_config ORDER BY id LIMIT 1');

        if ($config === null || !$config['is_active']) {
            throw new HttpException('ITIMS reporting is not enabled.', 503);
        }

        if (empty($config['api_key']) && empty($config['client_secret'])) {
            throw new HttpException(
                'No ITIMS credentials are configured. Submissions stay queued until they are.',
                503
            );
        }

        $headers = ['Content-Type: application/json', 'Accept: application/json'];

        if ($config['auth_type'] === 'API_KEY') {
            $headers[] = 'X-API-Key: ' . $config['api_key'];
        } elseif ($config['auth_type'] === 'BASIC') {
            $headers[] = 'Authorization: Basic '
                . base64_encode($config['client_id'] . ':' . $config['client_secret']);
        }

        $handle = curl_init((string) $config['api_endpoint']);

        curl_setopt_array($handle, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            // Bounded so the queue worker cannot hang on an unresponsive
            // government endpoint.
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);

        $body   = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error  = curl_error($handle);

        curl_close($handle);

        if ($body === false || $error !== '') {
            throw new HttpException('ITIMS unreachable: ' . $error, 502);
        }

        if ($status < 200 || $status >= 300) {
            throw new HttpException('ITIMS rejected the submission (HTTP ' . $status . ')', 502);
        }

        return ['status' => $status, 'body' => (string) $body];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function log(?string $status = null): array
    {
        $where    = '';
        $bindings = [];

        if ($status !== null && $status !== '') {
            $where      = ' WHERE l.sync_status = ?';
            $bindings[] = $status;
        }

        return DB::select(
            "SELECT l.*, r.reservation_code,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name,
                    g.nationality
               FROM itims_guest_logs l
               JOIN reservations r ON r.id = l.reservation_id
               JOIN guests g       ON g.id = l.guest_id"
            . $where
            . ' ORDER BY l.id DESC LIMIT 200',
            $bindings
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $row = DB::selectOne(
            "SELECT SUM(sync_status = 'PENDING')      AS pending,
                    SUM(sync_status = 'SENT')         AS sent,
                    SUM(sync_status = 'ACKNOWLEDGED') AS acknowledged,
                    SUM(sync_status = 'FAILED')       AS failed
               FROM itims_guest_logs"
        ) ?? [];

        return array_map('intval', $row) + ['config' => $this->config()];
    }
}
