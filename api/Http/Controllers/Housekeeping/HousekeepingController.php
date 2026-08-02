<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Housekeeping;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\HousekeepingTask;
use Stayio\Models\SystemConfig;
use Stayio\Services\HousekeepingService;

final class HousekeepingController extends Controller
{
    public function __construct(
        private readonly HousekeepingService $housekeeping = new HousekeepingService(),
    ) {
    }

    /**
     * GET /api/housekeeping/tasks[?date=&status=&assigned_to=&mine=1]
     *
     * The board. `mine=1` narrows it to the caller, which is what the mobile
     * handset uses — an attendant should see their own rooms, not all 34.
     */
    public function index(Request $request): Response
    {
        $date = $request->input('date') ?: SystemConfig::businessDate();

        $filters = [
            'date'      => $date,
            'status'    => $request->input('status'),
            'task_type' => $request->input('task_type'),
        ];

        if ($request->input('mine') === '1') {
            $filters['assigned_to'] = $request->userId();
        } elseif ($request->input('assigned_to')) {
            $filters['assigned_to'] = (int) $request->input('assigned_to');
        }

        return Response::data(HousekeepingTask::board($filters))
            ->withHeader('X-HK-Stats', (string) json_encode(HousekeepingTask::tally($date)));
    }

    /**
     * POST /api/housekeeping/tasks
     *
     * With no body, builds the day's list from the state of the rooms.
     * With room_id, creates one ad-hoc task.
     */
    public function store(Request $request): Response
    {
        $roomId = $request->input('room_id');

        if ($roomId === null) {
            return Response::item(
                $this->housekeeping->generateForDate($request->input('date'), $this->actorId($request)),
                201
            );
        }

        $input = $this->validate($request, [
            'room_id'   => 'required|int',
            'task_type' => 'string|in:CLEANING,INSPECTION,MAINTENANCE,TURNDOWN',
            'priority'  => 'string|in:LOW,NORMAL,HIGH,URGENT',
            'notes'     => 'string',
        ]);

        $id = HousekeepingTask::create($input + [
            'status'    => 'PENDING',
            'task_date' => SystemConfig::businessDate(),
        ]);

        return Response::item(HousekeepingTask::find($id), 201);
    }

    /**
     * PUT /api/housekeeping/tasks/{id}/assign
     */
    public function assign(Request $request): Response
    {
        $attendant = $request->input('assigned_to');

        return $this->item($this->housekeeping->assign(
            $this->id($request),
            $attendant === null || $attendant === '' ? null : (int) $attendant,
            $this->actorId($request)
        ));
    }

    /**
     * PUT /api/housekeeping/tasks/{id}/start
     */
    public function start(Request $request): Response
    {
        return $this->item($this->housekeeping->start(
            $this->id($request),
            $this->actorId($request),
            $this->actor($request)
        ));
    }

    /**
     * PUT /api/housekeeping/tasks/{id}/complete
     */
    public function complete(Request $request): Response
    {
        $photos = $request->input('photos');

        return $this->item($this->housekeeping->complete(
            $this->id($request),
            $this->actorId($request),
            $this->actor($request),
            $request->input('notes'),
            is_array($photos) ? $photos : null
        ));
    }

    /**
     * PUT /api/housekeeping/tasks/{id}/verify
     *
     * Body: { score: 1..5, notes? }. A score below 3 reopens the task.
     */
    public function verify(Request $request): Response
    {
        $input = $this->validate($request, [
            'score' => 'required|int',
            'notes' => 'string',
        ]);

        return $this->item($this->housekeeping->verify(
            $this->id($request),
            (int) $input['score'],
            $input['notes'] ?? null,
            $this->actorId($request),
            $this->actor($request)
        ));
    }

    /**
     * GET /api/housekeeping/attendants
     */
    public function attendants(Request $request): Response
    {
        return $this->collection(HousekeepingTask::attendants());
    }

    /**
     * GET /api/housekeeping/productivity[?date=]
     */
    public function productivity(Request $request): Response
    {
        return $this->collection(HousekeepingTask::productivity(
            $request->input('date') ?: SystemConfig::businessDate()
        ));
    }

    /**
     * GET /api/housekeeping/minibar-items
     */
    public function minibarItems(Request $request): Response
    {
        return $this->collection($this->housekeeping->minibarItems());
    }

    /**
     * POST /api/housekeeping/minibar
     *
     * Body: { room_id, task_id?, lines:[{item_id, quantity}] }
     */
    public function postMinibar(Request $request): Response
    {
        $input = $this->validate($request, [
            'room_id' => 'required|int',
            'task_id' => 'int',
        ]);

        $lines = $request->input('lines');

        if (!is_array($lines) || $lines === []) {
            return Response::error('Provide at least one item.', 422);
        }

        return Response::item($this->housekeeping->postMinibar(
            (int) $input['room_id'],
            $lines,
            isset($input['task_id']) ? (int) $input['task_id'] : null,
            $this->actorId($request)
        ), 201);
    }
}
