<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Accounting;

use Stayio\Core\Controller;
use Stayio\Core\DB;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\SystemConfig;
use Stayio\Services\Accounting\LedgerService;
use Stayio\Services\Accounting\PostingService;

final class LedgerController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledger = new LedgerService(),
        private readonly PostingService $posting = new PostingService(),
    ) {
    }

    /** GET /api/gl/accounts — the chart of accounts with balances. */
    public function accounts(Request $request): Response
    {
        return $this->collection($this->ledger->chartOfAccounts());
    }

    /** GET /api/gl/journals[?from=&to=&source=] */
    public function journals(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        return $this->collection($this->ledger->journals($from, $to, $request->input('source')));
    }

    /** GET /api/gl/journals/{id} */
    public function show(Request $request): Response
    {
        return $this->item($this->ledger->detail($this->id($request)));
    }

    /**
     * POST /api/gl/journals
     *
     * Body: { memo, journal_date?, lines: [{ account, debit|credit, memo? }] }
     * `account` accepts an id, a code such as "4000", or a system key.
     */
    public function post(Request $request): Response
    {
        $input = $this->validate($request, [
            'memo'         => 'required|string',
            'journal_date' => 'string',
        ]);

        $lines = $request->input('lines');

        if (!is_array($lines) || count($lines) < 2) {
            return Response::error('A journal needs at least two lines.', 422);
        }

        return Response::item(
            $this->ledger->post($lines, $input, $this->actorId($request)),
            201
        );
    }

    /** POST /api/gl/journals/{id}/reverse */
    public function reverse(Request $request): Response
    {
        $input = $this->validate($request, ['reason' => 'required|string']);

        return Response::item(
            $this->ledger->reverse($this->id($request), $input['reason'], $this->actorId($request)),
            201
        );
    }

    /** GET /api/gl/trial-balance[?from=&to=] */
    public function trialBalance(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        return Response::item($this->ledger->trialBalance($from, $to));
    }

    /** GET /api/gl/profit-loss[?from=&to=] */
    public function profitAndLoss(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        return Response::item($this->ledger->profitAndLoss($from, $to));
    }

    /** GET /api/gl/accounts/{id}/ledger[?from=&to=] */
    public function accountLedger(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        return Response::item($this->ledger->accountLedger($this->id($request), $from, $to));
    }

    /**
     * POST /api/gl/post-day
     *
     * Brings the ledger up to date from folio activity. Idempotent per day, so
     * running it again reports duplicates rather than doubling anything.
     */
    public function postDay(Request $request): Response
    {
        $from = $request->input('from');
        $to   = $request->input('to');

        if (is_string($from) && is_string($to) && $from !== '' && $to !== '') {
            return Response::item($this->posting->catchUp($from, $to, $this->actorId($request)));
        }

        return Response::item($this->posting->postFolioDay(
            (string) ($request->input('date') ?: SystemConfig::businessDate()),
            $this->actorId($request)
        ));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Request $request): array
    {
        $businessDate = SystemConfig::businessDate();

        return [
            (string) ($request->input('from') ?: date('Y-m-01', strtotime($businessDate))),
            (string) ($request->input('to') ?: $businessDate),
        ];
    }
}
