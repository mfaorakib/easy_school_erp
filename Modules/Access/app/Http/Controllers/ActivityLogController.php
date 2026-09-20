<?php

namespace Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Access\Models\ActivityLog;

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
        $q = trim((string) $request->get('q'));
        $from = $request->input('from');
        $to = $request->input('to');

        $logs = ActivityLog::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('description', 'like', "%{$q}%")
                ->orWhere('action', 'like', "%{$q}%")
                ->orWhere('causer_name', 'like', "%{$q}%")))
            ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('access::activity-logs.index', compact('logs', 'q', 'from', 'to'));
    }
}
