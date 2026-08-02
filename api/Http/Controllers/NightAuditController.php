<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\SystemConfig;
use Stayio\Services\NightAuditService;

final class NightAuditController extends Controller
{
    public function __construct(
        private readonly NightAuditService $audit = new NightAuditService(),
    ) {
    }

    /**
     * GET /api/night-audit/preflight
     *
     * What would block the close, plus the night's figures so the auditor can
     * sanity-check them before committing.
     */
    public function preflight(Request $request): Response
    {
        $businessDate = SystemConfig::businessDate();

        return Response::item(
            $this->audit->preflight($businessDate)
            + ['snapshot' => $this->audit->occupancySnapshot($businessDate)]
        );
    }

    /**
     * POST /api/night-audit/run
     *
     * Body: { force?: true } to close over failed pre-flight checks.
     */
    public function run(Request $request): Response
    {
        $force = $request->input('force');

        return Response::item($this->audit->run(
            $this->actorId($request),
            $force === true || $force === '1' || $force === 1
        ));
    }

    /**
     * GET /api/night-audit/history
     */
    public function history(Request $request): Response
    {
        return $this->collection($this->audit->history());
    }
}
