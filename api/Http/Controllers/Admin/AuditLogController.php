<?php

declare(strict_types=1);

namespace Stayio\Http\Controllers\Admin;

use Stayio\Core\Controller;
use Stayio\Core\Request;
use Stayio\Core\Response;
use Stayio\Models\AuditLog;

/**
 * The audit trail.
 *
 * Read-only by design: there is no endpoint here that writes, updates or
 * deletes a row. A trail an administrator can edit is not a trail.
 */
final class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $entityType = $request->input('entity_type');
        $entityId   = $request->input('entity_id');
        $limit      = (int) ($request->input('limit') ?: 100);
        $offset     = (int) ($request->input('offset') ?: 0);

        $rows = AuditLog::recent(
            is_string($entityType) && $entityType !== '' ? $entityType : null,
            $entityId !== null && $entityId !== '' ? (int) $entityId : null,
            $limit,
            $offset
        );

        // old_values/new_values are JSON columns; decoded here so the client is
        // not left parsing strings out of a JSON response.
        foreach ($rows as &$row) {
            foreach (['old_values', 'new_values'] as $column) {
                $decoded = json_decode((string) ($row[$column] ?? ''), true);
                $row[$column] = is_array($decoded) ? $decoded : null;
            }
        }
        unset($row);

        return Response::data($rows, AuditLog::countAll(
            is_string($entityType) && $entityType !== '' ? $entityType : null,
            $entityId !== null && $entityId !== '' ? (int) $entityId : null
        ));
    }
}
