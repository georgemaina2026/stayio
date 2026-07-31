<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\DB;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Throwable;

/**
 * Liveness probe. Public, so a load balancer or deployment script can call it
 * without a token — it therefore reports only whether dependencies answer,
 * never version or schema detail.
 */
final class HealthController extends Controller
{
    public function show(Request $request): Response
    {
        $database = 'ok';
        $healthy  = true;

        try {
            DB::selectOne('SELECT 1 AS ok');
        } catch (Throwable $e) {
            // The reason is logged, not returned: a connection error can carry
            // the host and username.
            error_log('[stayio] health check database failure: ' . $e->getMessage());
            $database = 'unavailable';
            $healthy  = false;
        }

        return Response::item([
            'status'   => $healthy ? 'ok' : 'degraded',
            'database' => $database,
            'time'     => date('c'),
        ], $healthy ? 200 : 503);
    }
}
