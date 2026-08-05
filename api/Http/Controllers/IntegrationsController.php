<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Services\ChannelManager\OTAService;
use Stayio\Services\ITIMSService;

/**
 * OTA channels and ITIMS reporting.
 */
final class IntegrationsController extends Controller
{
    public function __construct(
        private readonly OTAService $ota = new OTAService(),
        private readonly ITIMSService $itims = new ITIMSService(),
    ) {
    }

    // -- OTA -----------------------------------------------------------------

    /** GET /api/ota/status */
    public function otaStatus(Request $request): Response
    {
        return Response::item($this->ota->status());
    }

    /** GET /api/ota/mappings */
    public function otaMappings(Request $request): Response
    {
        return $this->collection($this->ota->mappings());
    }

    /** POST /api/ota/mappings */
    public function saveOtaMapping(Request $request): Response
    {
        $input = $this->validate($request, [
            'ota_name'              => 'required|string|in:BOOKINGCOM,EXPEDIA,AGODA,TRIPCOM',
            'ota_room_id'           => 'required|string',
            'internal_room_type_id' => 'required|int',
            'internal_rate_plan_id' => 'int',
        ]);

        return $this->collection($this->ota->saveMapping($input, $this->actorId($request)));
    }

    /** GET /api/ota/inbox[?status=] */
    public function otaInbox(Request $request): Response
    {
        return $this->collection($this->ota->inbox($request->input('status')));
    }

    /**
     * GET /api/ota/availability?ota_name=[&days=]
     *
     * The payload that would be pushed, so a mapping can be checked before the
     * connection is switched on.
     */
    public function otaAvailability(Request $request): Response
    {
        $input = $this->validate($request, [
            'ota_name' => 'required|string|in:BOOKINGCOM,EXPEDIA,AGODA,TRIPCOM',
            'days'     => 'int',
        ]);

        return $this->collection($this->ota->availabilityPayload(
            $input['ota_name'],
            (int) ($input['days'] ?? 30)
        ));
    }

    /** POST /api/ota/inbox/{id}/import */
    public function importOtaBooking(Request $request): Response
    {
        return Response::item(
            $this->ota->import($this->id($request), $this->actorId($request)),
            201
        );
    }

    /**
     * POST /api/ota/webhook/{channel}
     *
     * Public: a channel cannot present a Stayio token. Nothing is trusted here
     * beyond being stored — the payload is queued and only mapped on import,
     * which is an authenticated action.
     */
    public function otaWebhook(Request $request): Response
    {
        $channel = strtoupper((string) $request->route('channel'));

        $allowed = ['BOOKINGCOM', 'EXPEDIA', 'AGODA', 'TRIPCOM'];

        if (!in_array($channel, $allowed, true)) {
            return Response::error('Unknown channel.', 404);
        }

        $reference = $request->input('reservation_id') ?? $request->input('reference');

        if (!is_string($reference) || $reference === '') {
            return Response::error('A booking reference is required.', 422);
        }

        return Response::item(
            $this->ota->receive($channel, $reference, $request->all()),
            202
        );
    }

    // -- ITIMS ---------------------------------------------------------------

    /** GET /api/itims/config */
    public function itimsConfig(Request $request): Response
    {
        return Response::item($this->itims->config());
    }

    /** PUT /api/itims/config */
    public function saveItimsConfig(Request $request): Response
    {
        $input = $this->validate($request, [
            'api_endpoint'  => 'required|string',
            'auth_type'     => 'string|in:API_KEY,OAUTH2,BASIC',
            'property_code' => 'string',
            'is_active'     => 'int',
        ]);

        // Credentials are passed through unvalidated by the rule set and only
        // written when non-empty, so saving the form without retyping a key
        // does not clear it.
        foreach (['api_key', 'client_id', 'client_secret'] as $secret) {
            $value = $request->input($secret);

            if (is_string($value) && $value !== '') {
                $input[$secret] = $value;
            }
        }

        return Response::item($this->itims->saveConfig($input, $this->actorId($request)));
    }

    /** GET /api/itims/status */
    public function itimsStatus(Request $request): Response
    {
        return Response::item($this->itims->status());
    }

    /** GET /api/itims/log[?status=] */
    public function itimsLog(Request $request): Response
    {
        return $this->collection($this->itims->log($request->input('status')));
    }

    /** POST /api/itims/flush — send everything currently due. */
    public function flushItims(Request $request): Response
    {
        return Response::item($this->itims->flush());
    }

    /** POST /api/itims/log/{id}/retry */
    public function retryItims(Request $request): Response
    {
        $id = $this->id($request);

        try {
            return Response::item($this->itims->send($id));
        } catch (\Throwable $e) {
            // The row already records the failure and its next retry time; the
            // caller gets the reason rather than a bare 500.
            return Response::error($e->getMessage(), 502);
        }
    }
}
