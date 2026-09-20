<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Settings\Services\SettingsService;

class AppearanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.view', only: ['edit']),
            new Middleware('permission:settings.manage', only: ['update']),
        ];
    }

    public function edit(SettingsService $settings)
    {
        $s = $settings->group('appearance');

        return view('settings::appearance', compact('s'));
    }

    public function update(Request $request, SettingsService $settings)
    {
        $request->validate([
            'admin_primary_color' => ['required', 'string', 'max:20'],
            'admin_theme'         => ['required', 'in:light,dark'],
        ]);

        $settings->setMany($request->only('admin_primary_color', 'admin_theme'), 'appearance');

        return redirect()->route('settings.appearance')->with('status', 'Settings saved.');
    }
}
