<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Settings\Services\SettingsService;

class SmsSettingController extends Controller implements HasMiddleware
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
        $s = $settings->values(['sms_provider', 'sms_sender_id']);
        // The saved API key is never sent back to the browser - only whether one is saved.
        $hasKey = filled($settings->get('sms_api_key'));

        return view('settings::sms', compact('s', 'hasKey'));
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'sms_provider' => ['nullable', 'string', 'max:60'],
            'sms_api_key' => ['nullable', 'string', 'max:255'],
            'clear_sms_api_key' => ['nullable', 'boolean'],
            'sms_sender_id' => ['nullable', 'string', 'max:60'],
        ]);

        $pairs = collect($data)->only(['sms_provider', 'sms_sender_id'])->all();

        // Blank = keep the saved key; only a typed one replaces it, or the tick clears it.
        if (filled($data['sms_api_key'] ?? null)) {
            $pairs['sms_api_key'] = $data['sms_api_key'];
        } elseif ($request->boolean('clear_sms_api_key')) {
            $pairs['sms_api_key'] = '';
        }

        $settings->setMany($pairs, 'sms');

        return redirect()->route('settings.sms')->with('status', __('a10.settings_saved'));
    }
}
