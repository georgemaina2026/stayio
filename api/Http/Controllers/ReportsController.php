<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\SystemConfig;
use Stayio\Services\ReportingService;

final class ReportsController extends Controller
{
    public function __construct(
        private readonly ReportingService $reports = new ReportingService(),
    ) {
    }

    /**
     * GET /api/dashboard
     *
     * One aggregate call. Assembled server-side so every tile and chart
     * describes the same moment — a dozen parallel requests would each see a
     * slightly different one, and an occupancy figure that disagrees with the
     * room list beneath it destroys confidence in the whole screen.
     */
    public function dashboard(Request $request): Response
    {
        return Response::item($this->reports->dashboard());
    }

    /**
     * GET /api/accounting[?from=&to=]
     *
     * Defaults to the current month up to the business date.
     */
    public function accounting(Request $request): Response
    {
        $businessDate = SystemConfig::businessDate();

        $from = $request->input('from') ?: date('Y-m-01', strtotime($businessDate));
        $to   = $request->input('to') ?: $businessDate;

        return Response::item($this->reports->accounting((string) $from, (string) $to));
    }
}
