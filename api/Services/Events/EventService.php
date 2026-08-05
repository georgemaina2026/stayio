<?php

declare(strict_types=1);

namespace Stayio\Services\Events;

use Stayio\Core\DB;
use Stayio\Core\Exceptions\HttpException;
use Stayio\Models\AuditLog;
use Stayio\Models\SystemConfig;
use Stayio\Services\FolioService;

/**
 * Conference and banqueting: venue bookings, BEOs, deposits.
 *
 * Replaces three parked drafts — checkVenueConflict, calculateBEOTotal and
 * generateDepositSchedule — each of which was a bare `public function` at file
 * scope and therefore a PHP parse error. Their logic also had defects recorded
 * at the methods below.
 */
final class EventService
{
    public function __construct(
        private readonly FolioService $folios = new FolioService(),
    ) {
    }

    /**
     * Is a venue already committed for an overlapping period?
     *
     * The draft this replaces had two faults: it read `$result->conflicts` when
     * DB::selectOne returns an array, so it fatally errored on every call; and
     * its overlap test had a redundant second clause that also matched an event
     * merely *starting* at the moment another ended, reporting a clash between
     * two bookings that could run back to back.
     *
     * The correct test is the standard half-open one: a clash exists when
     * existing.start < requested.end AND existing.end > requested.start.
     */
    public function hasConflict(
        int $venueId,
        string $date,
        string $start,
        string $end,
        ?int $excludeEventId = null,
    ): ?array {
        $bindings = [$venueId, $date, $end, $start];
        $exclude  = '';

        if ($excludeEventId !== null) {
            $exclude    = ' AND e.id <> ?';
            $bindings[] = $excludeEventId;
        }

        return DB::selectOne(
            "SELECT e.id, e.event_code, e.event_name, ev.start_time, ev.end_time
               FROM event_venues ev
               JOIN events e ON e.id = ev.event_id
              WHERE ev.venue_id = ?
                AND ev.usage_date = ?
                AND e.status NOT IN ('CANCELLED','COMPLETED')
                AND ev.start_time < ?
                AND ev.end_time   > ?
                {$exclude}
              LIMIT 1",
            $bindings
        );
    }

    /**
     * Create an event and hold its venue.
     *
     * @param array<string, mixed> $data
     * @param array<int, array{venue_id:int, usage_date:string, start_time:string, end_time:string, layout_id?:int}> $venues
     * @return array<string, mixed>
     */
    public function create(array $data, array $venues, int $userId): array
    {
        if ($venues === []) {
            throw new HttpException('An event needs at least one venue booking.', 422);
        }

        return DB::transaction(function () use ($data, $venues, $userId): array {
            // Checked inside the transaction, so two coordinators booking the
            // same ballroom cannot both succeed.
            foreach ($venues as $slot) {
                $clash = $this->hasConflict(
                    (int) $slot['venue_id'],
                    (string) $slot['usage_date'],
                    (string) $slot['start_time'],
                    (string) $slot['end_time']
                );

                if ($clash !== null) {
                    throw HttpException::conflict(sprintf(
                        'That venue is already held by %s (%s) from %s to %s on %s.',
                        $clash['event_name'],
                        $clash['event_code'],
                        substr((string) $clash['start_time'], 0, 5),
                        substr((string) $clash['end_time'], 0, 5),
                        $slot['usage_date']
                    ));
                }
            }

            $eventId = DB::insert('events', [
                'event_code'       => $this->nextCode(),
                'event_name'       => $data['event_name'],
                'client_id'        => $data['client_id'] ?? null,
                'event_type'       => $data['event_type'],
                'primary_venue_id' => (int) $venues[0]['venue_id'],
                'setup_start'      => $data['setup_start'] ?? null,
                'event_start'      => $data['event_start'],
                'event_end'        => $data['event_end'] ?? null,
                'breakdown_end'    => $data['breakdown_end'] ?? null,
                'status'           => $data['status'] ?? 'ENQUIRY',
                'expected_pax'     => $data['expected_pax'] ?? null,
                'guaranteed_pax'   => $data['guaranteed_pax'] ?? null,
                'deposit_percent'  => $data['deposit_percent'] ?? 30,
                'created_by'       => $userId,
            ]);

            foreach ($venues as $slot) {
                DB::insert('event_venues', [
                    'event_id'   => $eventId,
                    'venue_id'   => (int) $slot['venue_id'],
                    'layout_id'  => $slot['layout_id'] ?? null,
                    'usage_date' => $slot['usage_date'],
                    'start_time' => $slot['start_time'],
                    'end_time'   => $slot['end_time'],
                ]);
            }

            AuditLog::record($userId, 'EVENT_CREATED', 'event', $eventId, null, [
                'name' => $data['event_name'],
            ]);

            return $this->detail($eventId);
        });
    }

    /**
     * Create the next revision of a BEO.
     *
     * Revisions are additive rather than edits in place: a kitchen working from
     * revision 2 must still be able to see what revision 1 said.
     *
     * @param array<int, array<string, mixed>> $lines
     * @return array<string, mixed>
     */
    public function saveBeo(int $eventId, array $lines, array $data, int $userId): array
    {
        return DB::transaction(function () use ($eventId, $lines, $data, $userId): array {
            $event = DB::selectOne('SELECT * FROM events WHERE id = ? FOR UPDATE', [$eventId]);

            if ($event === null) {
                throw HttpException::notFound('Event ' . $eventId);
            }

            $latest = DB::selectOne(
                'SELECT COALESCE(MAX(revision), 0) AS revision FROM event_beos WHERE event_id = ?',
                [$eventId]
            );

            $revision = ((int) ($latest['revision'] ?? 0)) + 1;

            $beoId = DB::insert('event_beos', [
                'event_id'             => $eventId,
                'beo_number'           => $event['event_code'] . '-BEO-' . $revision,
                'beo_date'             => $data['beo_date'] ?? date('Y-m-d', strtotime((string) $event['event_start'])),
                'revision'             => $revision,
                'status'               => 'DRAFT',
                'expected_attendees'   => $data['expected_attendees'] ?? $event['expected_pax'],
                'guaranteed_attendees' => $data['guaranteed_attendees'] ?? $event['guaranteed_pax'],
                'room_setup'           => $data['room_setup'] ?? null,
                'av_requirements'      => $data['av_requirements'] ?? null,
                'special_instructions' => $data['special_instructions'] ?? null,
                'billing_instructions' => $data['billing_instructions'] ?? null,
                'created_by'           => $userId,
            ]);

            foreach ($lines as $index => $line) {
                $quantity = (float) ($line['quantity'] ?? 1);
                $unit     = (float) ($line['unit_price'] ?? 0);

                DB::insert('beo_line_items', [
                    'beo_id'                 => $beoId,
                    'line_type'              => $line['line_type'],
                    'description'            => $line['description'],
                    'quantity'               => $quantity,
                    'uom'                    => $line['uom'] ?? null,
                    'unit_price'             => $unit,
                    'total_price'            => round($quantity * $unit, 2),
                    'service_charge_percent' => $line['service_charge_percent'] ?? 10,
                    'tax_percent'            => $line['tax_percent'] ?? SystemConfig::taxRate(),
                    'timing'                 => $line['timing'] ?? null,
                    'location_note'          => $line['location_note'] ?? null,
                    'display_order'          => $index,
                ]);
            }

            $totals = $this->beoTotal($beoId);

            DB::update('events', ['total_value' => $totals['grand_total']],
                'id = :where_id', ['where_id' => $eventId]);

            AuditLog::record($userId, 'BEO_SAVED', 'event', $eventId, null, [
                'revision' => $revision,
                'total'    => $totals['grand_total'],
            ]);

            return $this->detail($eventId);
        });
    }

    /**
     * Price a BEO.
     *
     * The draft this replaces computed tax on (line + service charge), which is
     * the right order, but summed `$item->quantity * $item->unit_price` through
     * object access on array rows and so could not run. Totals are computed in
     * SQL here so a hundred-line BEO is one query.
     *
     * @return array<string, float>
     */
    public function beoTotal(int $beoId): array
    {
        $row = DB::selectOne(
            'SELECT
                 ROUND(SUM(quantity * unit_price), 2) AS subtotal,
                 ROUND(SUM(quantity * unit_price * service_charge_percent / 100), 2) AS service_charge,
                 ROUND(SUM((quantity * unit_price)
                       * (1 + service_charge_percent / 100)
                       * tax_percent / 100), 2) AS tax
               FROM beo_line_items WHERE beo_id = ?',
            [$beoId]
        ) ?? [];

        $subtotal = round((float) ($row['subtotal'] ?? 0), 2);
        $service  = round((float) ($row['service_charge'] ?? 0), 2);
        $tax      = round((float) ($row['tax'] ?? 0), 2);

        return [
            'subtotal'       => $subtotal,
            'service_charge' => $service,
            'tax'            => $tax,
            'grand_total'    => round($subtotal + $service + $tax, 2),
        ];
    }

    /**
     * Build the deposit schedule.
     *
     * The draft used `(new DateTime($event->event_start))->modify(...)` and
     * inserted a DateTime object straight into a DATE column. It also had no
     * guard against being run twice, so calling it again doubled the schedule.
     *
     * @return array<int, array<string, mixed>>
     */
    public function generateDeposits(int $eventId, int $userId): array
    {
        return DB::transaction(function () use ($eventId, $userId): array {
            $event = DB::selectOne('SELECT * FROM events WHERE id = ? FOR UPDATE', [$eventId]);

            if ($event === null) {
                throw HttpException::notFound('Event ' . $eventId);
            }

            $total = (float) $event['total_value'];

            if ($total <= 0) {
                throw HttpException::conflict(
                    'Price the BEO before generating a deposit schedule.'
                );
            }

            // Anything already paid is left alone; only unpaid instalments are
            // rebuilt, so re-pricing an event does not wipe a received deposit.
            DB::statement(
                "DELETE FROM event_deposits WHERE event_id = ? AND paid_amount = 0",
                [$eventId]
            );

            $schedule = [
                ['description' => 'Initial deposit', 'percent' => 30, 'days_before' => 90],
                ['description' => 'Second deposit',  'percent' => 40, 'days_before' => 30],
                ['description' => 'Final payment',   'percent' => 30, 'days_before' => 7],
            ];

            $start = strtotime((string) $event['event_start']);
            $number = 0;

            foreach ($schedule as $instalment) {
                $number++;

                $existing = DB::selectOne(
                    'SELECT id FROM event_deposits WHERE event_id = ? AND deposit_number = ?',
                    [$eventId, $number]
                );

                if ($existing !== null) {
                    continue;
                }

                $dueDate = date('Y-m-d', $start - ($instalment['days_before'] * 86400));

                // A deposit due in the past is due immediately rather than
                // backdated, which is what happens on a late booking.
                if ($dueDate < date('Y-m-d')) {
                    $dueDate = date('Y-m-d');
                }

                DB::insert('event_deposits', [
                    'event_id'       => $eventId,
                    'deposit_number' => $number,
                    'description'    => $instalment['description'],
                    'percent_due'    => $instalment['percent'],
                    'amount_due'     => round($total * $instalment['percent'] / 100, 2),
                    'due_date'       => $dueDate,
                    'status'         => 'PENDING',
                ]);
            }

            AuditLog::record($userId, 'EVENT_DEPOSITS_GENERATED', 'event', $eventId);

            return DB::select(
                'SELECT * FROM event_deposits WHERE event_id = ? ORDER BY deposit_number',
                [$eventId]
            );
        });
    }

    /**
     * Confirm an event. Requires the first deposit to be settled, which is what
     * the status pipeline in the specification means by "deposit required to
     * confirm".
     */
    public function confirm(int $eventId, int $userId): array
    {
        return DB::transaction(function () use ($eventId, $userId): array {
            $event = DB::selectOne('SELECT * FROM events WHERE id = ? FOR UPDATE', [$eventId]);

            if ($event === null) {
                throw HttpException::notFound('Event ' . $eventId);
            }

            $paid = DB::selectOne(
                'SELECT COALESCE(SUM(paid_amount), 0) AS paid FROM event_deposits WHERE event_id = ?',
                [$eventId]
            );

            $first = DB::selectOne(
                'SELECT amount_due FROM event_deposits WHERE event_id = ? ORDER BY deposit_number LIMIT 1',
                [$eventId]
            );

            if ($first === null) {
                throw HttpException::conflict('Generate the deposit schedule first.');
            }

            if ((float) ($paid['paid'] ?? 0) + 0.01 < (float) $first['amount_due']) {
                throw HttpException::conflict(sprintf(
                    'The initial deposit of %s %s has not been received.',
                    SystemConfig::currency(),
                    number_format((float) $first['amount_due'], 2)
                ));
            }

            DB::update('events', ['status' => 'CONFIRMED'], 'id = :where_id', ['where_id' => $eventId]);

            AuditLog::record($userId, 'EVENT_CONFIRMED', 'event', $eventId);

            return $this->detail($eventId);
        });
    }

    /**
     * Record a deposit payment against the event's folio.
     */
    public function recordDeposit(int $depositId, float $amount, string $method, int $userId): array
    {
        return DB::transaction(function () use ($depositId, $amount, $method, $userId): array {
            $deposit = DB::selectOne(
                'SELECT * FROM event_deposits WHERE id = ? FOR UPDATE',
                [$depositId]
            );

            if ($deposit === null) {
                throw HttpException::notFound('Deposit ' . $depositId);
            }

            $eventId = (int) $deposit['event_id'];
            $folioId = $this->ensureFolio($eventId, $userId);

            $this->folios->postPayment($folioId, $method, $amount, $userId,
                'EVENT-DEP-' . $depositId);

            $paid = round((float) $deposit['paid_amount'] + $amount, 2);
            $due  = (float) $deposit['amount_due'];

            DB::update('event_deposits', [
                'paid_amount' => $paid,
                'paid_date'   => date('Y-m-d'),
                'status'      => $paid + 0.01 >= $due ? 'PAID' : 'PARTIAL',
            ], 'id = :where_id', ['where_id' => $depositId]);

            DB::statement(
                'UPDATE events SET deposit_paid = (
                     SELECT COALESCE(SUM(paid_amount), 0) FROM event_deposits WHERE event_id = ?
                 ) WHERE id = ?',
                [$eventId, $eventId]
            );

            return $this->detail($eventId);
        });
    }

    /**
     * Post the event's charges to its folio, so banqueting revenue lands in the
     * same ledger as everything else.
     */
    public function chargeToFolio(int $eventId, int $userId): array
    {
        $event = DB::selectOne('SELECT * FROM events WHERE id = ?', [$eventId]);

        if ($event === null) {
            throw HttpException::notFound('Event ' . $eventId);
        }

        if ((float) $event['total_value'] <= 0) {
            throw HttpException::conflict('This event has no priced BEO to charge.');
        }

        $folioId = $this->ensureFolio($eventId, $userId);

        $this->folios->postCharge(
            $folioId,
            'CONF',
            $event['event_name'] . ' (' . $event['event_code'] . ')',
            (float) $event['total_value'],
            $userId,
            // Idempotent on the event, so a second click cannot double-charge.
            'EVENT-' . $event['event_code']
        );

        return $this->detail($eventId);
    }

    /**
     * Events use a folio like a guest does, so conference revenue, deposits and
     * settlement all live in one ledger.
     */
    private function ensureFolio(int $eventId, int $userId): int
    {
        $event = DB::selectOne('SELECT * FROM events WHERE id = ?', [$eventId]);

        if ($event['folio_id'] !== null) {
            return (int) $event['folio_id'];
        }

        $folioId = DB::insert('folios', [
            'folio_number' => 'EVT-' . $event['event_code'],
            'guest_id'     => $event['client_id'],
            'folio_type'   => 'GROUP',
            'status'       => 'OPEN',
        ]);

        DB::update('events', ['folio_id' => $folioId], 'id = :where_id', ['where_id' => $eventId]);

        return $folioId;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listing(?string $status = null): array
    {
        $where    = '';
        $bindings = [];

        if ($status !== null && $status !== '') {
            $where      = ' WHERE e.status = ?';
            $bindings[] = $status;
        }

        return DB::select(
            "SELECT e.*, v.name AS venue_name,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS client_name,
                    f.balance AS folio_balance,
                    (SELECT COUNT(*) FROM event_beos b WHERE b.event_id = e.id) AS beo_count,
                    (SELECT COALESCE(SUM(amount_due), 0) FROM event_deposits d
                      WHERE d.event_id = e.id) AS deposits_due,
                    (SELECT COUNT(*) FROM event_deposits d
                      WHERE d.event_id = e.id AND d.status <> 'PAID'
                        AND d.due_date < CURDATE()) AS deposits_overdue
               FROM events e
               LEFT JOIN venues v ON v.id = e.primary_venue_id
               LEFT JOIN guests g ON g.id = e.client_id
               LEFT JOIN folios f ON f.id = e.folio_id"
            . $where
            . ' ORDER BY e.event_start DESC LIMIT 200',
            $bindings
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $eventId): array
    {
        $event = DB::selectOne(
            "SELECT e.*, v.name AS venue_name,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS client_name,
                    f.balance AS folio_balance, f.folio_number
               FROM events e
               LEFT JOIN venues v ON v.id = e.primary_venue_id
               LEFT JOIN guests g ON g.id = e.client_id
               LEFT JOIN folios f ON f.id = e.folio_id
              WHERE e.id = ?",
            [$eventId]
        );

        if ($event === null) {
            throw HttpException::notFound('Event ' . $eventId);
        }

        $event['venues'] = DB::select(
            'SELECT ev.*, v.name AS venue_name, l.layout_name, l.capacity
               FROM event_venues ev
               JOIN venues v ON v.id = ev.venue_id
               LEFT JOIN venue_layouts l ON l.id = ev.layout_id
              WHERE ev.event_id = ? ORDER BY ev.usage_date, ev.start_time',
            [$eventId]
        );

        $event['beos'] = DB::select(
            'SELECT * FROM event_beos WHERE event_id = ? ORDER BY revision DESC',
            [$eventId]
        );

        foreach ($event['beos'] as &$beo) {
            $beo['lines']  = DB::select(
                'SELECT * FROM beo_line_items WHERE beo_id = ? ORDER BY display_order, id',
                [(int) $beo['id']]
            );
            $beo['totals'] = $this->beoTotal((int) $beo['id']);
        }
        unset($beo);

        $event['deposits'] = DB::select(
            'SELECT * FROM event_deposits WHERE event_id = ? ORDER BY deposit_number',
            [$eventId]
        );

        return $event;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function venues(): array
    {
        $venues = DB::select('SELECT * FROM venues WHERE is_active = 1 ORDER BY name');

        foreach ($venues as &$venue) {
            $venue['layouts'] = DB::select(
                'SELECT * FROM venue_layouts WHERE venue_id = ? ORDER BY capacity DESC',
                [(int) $venue['id']]
            );
        }
        unset($venue);

        return $venues;
    }

    private function nextCode(): string
    {
        $row = DB::selectOne(
            'SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(event_code, "-", -1) AS UNSIGNED)), 0) AS last
               FROM events WHERE event_code LIKE "EVT-%"'
        );

        return sprintf('EVT-%05d', ((int) ($row['last'] ?? 0)) + 1);
    }
}
