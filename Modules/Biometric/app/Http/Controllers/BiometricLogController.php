<?php

namespace Modules\Biometric\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Models\BiometricLog;

/**
 * Raw punches pulled from the devices. They are an audit trail: the list and the
 * detail page are read-only, there is deliberately no delete.
 */
class BiometricLogController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:biometric.view')];
    }

    public function index(Request $request)
    {
        // Filters come from the query string, so a hand-edited URL can hold
        // anything (arrays, "garbage" for a date). A filter that isn't well
        // formed is simply ignored instead of reaching the query.
        $rawDevice = $request->input('device_id');
        $deviceId = is_string($rawDevice) && ctype_digit($rawDevice) && strlen($rawDevice) <= 18 ? $rawDevice : null;

        $rawDate = $request->input('date');
        $date = is_string($rawDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate)
            && checkdate((int) substr($rawDate, 5, 2), (int) substr($rawDate, 8, 2), (int) substr($rawDate, 0, 4))
            ? $rawDate : null;

        $status = in_array($request->input('status'), ['applied', 'pending'], true) ? $request->input('status') : null;

        $term = is_string($request->query('q')) ? Str::limit(trim($request->query('q')), 100, '') : '';

        $logs = BiometricLog::with(['device', 'enrollable'])
            ->when($term !== '', function ($q) use ($term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $q->where(fn ($w) => $w->where('device_user_id', 'like', $like)
                    ->orWhereHas('device', fn ($d) => $d->where('name', 'like', $like)));
            })
            ->when($deviceId, fn ($q) => $q->where('biometric_device_id', $deviceId))
            ->when($date, fn ($q) => $q->whereDate('punch_time', $date))
            ->when($status === 'applied', fn ($q) => $q->whereNotNull('attendance_written_at'))
            ->when($status === 'pending', fn ($q) => $q->whereNull('attendance_written_at'))
            ->orderByDesc('punch_time')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request, 50))
            ->withQueryString();

        return view('biometric::logs.index', [
            'logs' => $logs,
            'devices' => BiometricDevice::withTrashed()->orderBy('name')->pluck('name', 'id'),
            'deviceId' => $deviceId,
            'date' => $date,
        ]);
    }

    public function show(BiometricLog $log)
    {
        $log->load(['device', 'enrollable']);

        return view('biometric::logs.show', compact('log'));
    }
}
