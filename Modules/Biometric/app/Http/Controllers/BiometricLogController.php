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
        $deviceId = $request->input('device_id');
        $date = $request->input('date');

        $logs = BiometricLog::with(['device', 'enrollable'])
            ->when($deviceId, fn ($q) => $q->where('biometric_device_id', $deviceId))
            ->when($date, fn ($q) => $q->whereDate('punch_time', $date))
            ->orderByDesc('punch_time')
            ->paginate(50)
            ->withQueryString();

        return view('biometric::logs.index', [
            'logs'     => $logs,
            'devices'  => BiometricDevice::orderBy('name')->get(),
            'deviceId' => $deviceId,
            'date'     => $date,
        ]);
    }
}
