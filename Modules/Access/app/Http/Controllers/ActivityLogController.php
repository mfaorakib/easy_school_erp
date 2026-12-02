<?php

namespace Modules\Access\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Access\Models\ActivityLog;

/**
 * The audit trail. View-only on purpose: an audit log that can be edited or trashed is not one,
 * so there is no Edit / Delete / Trash here — just a paginated, filterable, numbered list and a
 * detail page.
 */
class ActivityLogController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:activity_log.view'),
        ];
    }

    public function index(Request $request)
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $logs = ActivityLog::query()
            ->tap(fn ($q) => TableQuery::search($q, $request, ['description', 'action', 'causer_name']))
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->query('action')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('to')))
            ->latest('id')
            ->paginate(TableQuery::perPage($request, 30))
            ->withQueryString();

        return view('access::activity-logs.index', [
            'logs' => $logs,
            'actions' => ActivityLog::query()->distinct()->orderBy('action')->pluck('action')->mapWithKeys(fn ($a) => [$a => $a])->all(),
        ]);
    }

    public function show(ActivityLog $activityLog)
    {
        return view('access::activity-logs.show', ['log' => $activityLog]);
    }
}
