<?php

namespace App\Domains\Audit\Http\Controllers;

use App\Domains\Audit\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Support\DubaiTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->with('actor:id,username,name')
            ->orderByDesc('id');

        if ($eventType = $request->string('event_type')->trim()->value()) {
            $query->whereRaw('LOWER(event_type) LIKE ?', ['%'.mb_strtolower($eventType).'%']);
        }

        if ($actorId = $request->integer('actor_user_id')) {
            $query->where('actor_user_id', $actorId);
        }

        if ($dateFrom = $request->string('date_from')->trim()->value()) {
            $query->where('created_at', '>=', DubaiTime::toUtc($dateFrom.' 00:00:00'));
        }

        if ($dateTo = $request->string('date_to')->trim()->value()) {
            $query->where('created_at', '<=', DubaiTime::toUtc($dateTo.' 23:59:59'));
        }

        $logs = $query->paginate(min($request->integer('per_page', 25), 100));
        $logs->getCollection()->transform(function (AuditLog $log) {
            return [
                'id' => $log->id,
                'event_type' => $log->event_type,
                'auditable_type' => $log->auditable_type,
                'auditable_id' => $log->auditable_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'created_at_utc' => $log->created_at?->toIso8601String(),
                'created_at_dubai' => $log->created_at ? DubaiTime::toDubai($log->created_at)->format('Y-m-d H:i:s') : null,
                'actor' => $log->actor,
            ];
        });

        return response()->json($logs);
    }
}
