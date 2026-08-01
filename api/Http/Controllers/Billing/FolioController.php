<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Billing;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\Folio;
use Stayio\Services\FolioService;

/**
 * Guest folios: the in-house list the POS charges against, the ledger, and
 * posting of charges, payments and reversals.
 */
final class FolioController extends Controller
{
    public function __construct(
        private readonly FolioService $folios = new FolioService(),
    ) {
    }

    /**
     * GET /api/folios[?status=OPEN]
     */
    public function index(Request $request): Response
    {
        $status = $request->input('status');

        $rows = \Stayio\Core\DB::select(
            "SELECT f.*, res.reservation_code,
                    TRIM(CONCAT(COALESCE(g.first_name,''),' ',COALESCE(g.last_name,''))) AS guest_name
               FROM folios f
               LEFT JOIN reservations res ON res.id = f.reservation_id
               LEFT JOIN guests g         ON g.id = f.guest_id"
            . (is_string($status) && $status !== '' ? ' WHERE f.status = ?' : '')
            . ' ORDER BY f.id DESC',
            is_string($status) && $status !== '' ? [$status] : []
        );

        return $this->collection($rows);
    }

    /**
     * GET /api/folios/in-house[?search=]
     *
     * Guests in house on the business date with an open folio. This is what the
     * POS room-charge lookup calls, so it is intentionally cheap and returns
     * only what a cashier needs to identify the right guest.
     */
    public function inHouse(Request $request): Response
    {
        $search = $request->input('search');

        $rows = Folio::inHouse(is_string($search) ? $search : null);

        return $this->collection($rows);
    }

    /**
     * GET /api/folios/{id}
     */
    public function show(Request $request): Response
    {
        $id = $this->id($request);

        $folio = Folio::detail($id);

        if ($folio === null) {
            return Response::error('Folio not found.', 404);
        }

        $folio['transactions'] = Folio::transactions($id);

        return $this->item($folio);
    }

    /**
     * GET /api/folios/{id}/transactions
     */
    public function transactions(Request $request): Response
    {
        return $this->collection(Folio::transactions($this->id($request)));
    }

    /**
     * POST /api/folios/{id}/charges
     *
     * Body: { department_code, description, amount, reference? }
     *
     * `reference` is an idempotency key. Posting twice with the same reference
     * returns the original transaction rather than charging again — which is
     * what lets the POS safely retry a room charge whose response it never saw.
     */
    public function postCharge(Request $request): Response
    {
        $id = $this->id($request);

        $input = $this->validate($request, [
            'department_code' => 'required|string',
            'description'     => 'required|string',
            'amount'          => 'required|numeric',
            'reference'       => 'string',
        ]);

        $result = $this->folios->postCharge(
            $id,
            strtoupper($input['department_code']),
            $input['description'],
            (float) $input['amount'],
            $this->actorId($request),
            $input['reference'] ?? null
        );

        return Response::item([
            'transaction' => $result['transaction'],
            'folio'       => $result['folio'],
            // Surfaced so a caller can tell "posted" from "already posted".
            'duplicate'   => $result['duplicate'],
        ], $result['duplicate'] ? 200 : 201);
    }

    /**
     * POST /api/folios/{id}/payments
     */
    public function postPayment(Request $request): Response
    {
        $id = $this->id($request);

        $input = $this->validate($request, [
            'method'         => 'required|string|in:CASH,CREDIT_CARD,DEBIT_CARD,MOBILE_MONEY,BANK_TRANSFER',
            'amount'         => 'required|numeric',
            'reference'      => 'string',
            'card_last_four' => 'string',
        ]);

        $result = $this->folios->postPayment(
            $id,
            $input['method'],
            (float) $input['amount'],
            $this->actorId($request),
            $input['reference'] ?? null,
            $input['card_last_four'] ?? null
        );

        return Response::item($result, 201);
    }

    /**
     * POST /api/folios/{id}/reverse
     *
     * Body: { transaction_id, reason }
     */
    public function reverse(Request $request): Response
    {
        $input = $this->validate($request, [
            'transaction_id' => 'required|int',
            'reason'         => 'required|string',
        ]);

        return Response::item(
            $this->folios->reverse(
                $input['transaction_id'],
                $input['reason'],
                $this->actorId($request)
            ),
            201
        );
    }

    /**
     * PUT /api/folios/{id}/close
     */
    public function close(Request $request): Response
    {
        return $this->item($this->folios->close($this->id($request), $this->actorId($request)));
    }
}
