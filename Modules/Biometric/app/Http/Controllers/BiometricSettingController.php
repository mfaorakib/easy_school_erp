<?php

namespace Modules\Biometric\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Settings\Services\SettingsService;

class BiometricSettingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:biometric.view', only: ['edit']),
            new Middleware('permission:biometric.edit', only: ['update']),
        ];
    }

    public function edit(SettingsService $settings)
    {
        $s = $settings->group('biometric');

        return view('biometric::settings.edit', compact('s'));
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'staff_day_start'             => ['required', 'date_format:H:i'],
            'staff_late_grace_minutes'    => ['required', 'integer', 'min:0', 'max:120'],
            'student_day_start'           => ['required', 'date_format:H:i'],
            'student_late_grace_minutes'  => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        $settings->setMany($data, 'biometric');

        return redirect()->route('biometric.settings.edit')->with('status', 'Settings saved.');
    }
}
