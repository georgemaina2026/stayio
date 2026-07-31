<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\SystemConfig;

/**
 * Property settings for the client: currency, tax rate, business date and the
 * standard check-in/out times.
 *
 * Available to any authenticated user because every screen that shows money or
 * a date needs it; nothing sensitive is exposed (see
 * SystemConfig::clientSettings).
 */
final class ConfigController extends Controller
{
    public function index(Request $request): Response
    {
        return Response::item(SystemConfig::clientSettings());
    }
}
