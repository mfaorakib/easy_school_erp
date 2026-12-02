<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Settings\Services\SettingsService;

class EmailSettingController extends Controller implements HasMiddleware
{
    private const KEYS = ['mail_host', 'mail_port', 'mail_username', 'mail_encryption', 'mail_from_address', 'mail_from_name'];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.view', only: ['edit']),
            new Middleware('permission:settings.manage', only: ['update']),
        ];
    }

    public function edit(SettingsService $settings)
    {
        $s = $settings->values(self::KEYS);
        $s['mail_encryption'] ??= 'tls';
        // The saved password is never sent back to the browser - only whether one is saved.
        $hasPassword = filled($settings->get('mail_password'));

        return view('settings::email', compact('s', 'hasPassword'));
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'mail_host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._\-]+$/'],
            // A TCP port: 1-65535 (99999 used to be saved and then broke every outgoing mail).
            'mail_port' => ['nullable', 'integer', 'between:1,65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'clear_mail_password' => ['nullable', 'boolean'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
        ], [
            'mail_host.regex' => __('a10.host_format'),
            'mail_port.between' => __('a10.port_range'),
        ]);

        $pairs = collect($data)->only(self::KEYS)->all();

        // Blank = keep the saved password; only a typed one replaces it, or the tick clears it.
        if (filled($data['mail_password'] ?? null)) {
            $pairs['mail_password'] = $data['mail_password'];
        } elseif ($request->boolean('clear_mail_password')) {
            $pairs['mail_password'] = '';
        }

        $settings->setMany($pairs, 'email');

        return redirect()->route('settings.email')->with('status', __('a10.settings_saved'));
    }
}
