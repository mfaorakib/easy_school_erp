<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Settings\Services\SettingsService;

class AppearanceController extends Controller implements HasMiddleware
{
    /** A real hex colour (#abc or #aabbcc) - the value is printed into CSS, so nothing else may through. */
    public const HEX_COLOR = '/^#(?:[0-9a-fA-F]{3}){1,2}$/D';

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.view', only: ['edit']),
            new Middleware('permission:settings.manage', only: ['update']),
        ];
    }

    public function edit(SettingsService $settings)
    {
        $s = $settings->values(['admin_primary_color', 'admin_theme']);
        $s['admin_primary_color'] = filled($s['admin_primary_color']) && preg_match(self::HEX_COLOR, $s['admin_primary_color'])
            ? $s['admin_primary_color']
            : '#4f46e5';
        $s['admin_theme'] = $s['admin_theme'] === 'dark' ? 'dark' : 'light';

        return view('settings::appearance', compact('s'));
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'admin_primary_color' => ['required', 'string', 'regex:'.self::HEX_COLOR],
            'admin_theme' => ['required', 'in:light,dark'],
        ], [
            'admin_primary_color.regex' => __('a10.hex_colour'),
        ]);

        $settings->setMany($data, 'appearance');

        return redirect()->route('settings.appearance')->with('status', __('a10.settings_saved'));
    }
}
