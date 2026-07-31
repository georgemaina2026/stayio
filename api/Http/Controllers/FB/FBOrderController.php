<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\FB;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Services\FB\KitchenRoutingService;

/**
 * Moved from api/fb/order/FBOrderController.php.
 */
final class FBOrderController extends Controller
{
    public function __construct(
        private readonly KitchenRoutingService $routing = new KitchenRoutingService(),
    ) {
    }

    /**
     * POST /api/fb/orders/{id}/send
     */
    public function sendToKitchen(Request $request): Response
    {
        $tickets = $this->routing->send($this->id($request), $this->actor($request));

        return $this->ok('Sent to kitchen', [
            'tickets' => $tickets,
            'count'   => count($tickets),
        ]);
    }
}
