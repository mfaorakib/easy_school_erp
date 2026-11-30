<?php

namespace Modules\Biometric\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Models\BiometricLog;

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

        $logs = BiometricLog::with(['device', 'enrollable'])
            ->when($deviceId, fn ($q) => $q->where('biometric_device_id', $deviceId))
            ->when($date, fn ($q) => $q->whereDate('punch_time', $date))
            ->orderByDesc('punch_time')
            ->paginate(50)
            ->withQueryString();

        return view('biometric::logs.index', [
            'logs' => $logs,
            'devices' => BiometricDevice::orderBy('name')->get(),
            'deviceId' => $deviceId,
            'date' => $date,
        ]);
    }
}
