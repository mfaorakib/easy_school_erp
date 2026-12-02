<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Builder\Models\SiteSetting;
use Modules\Settings\Services\SettingsService;

class GeneralSettingController extends Controller implements HasMiddleware
{
    private const KEYS = ['school_name', 'address', 'phone', 'email', 'currency_code', 'currency_symbol'];

    /** What the currency boxes show until the school saves its own (they used to open blank). */
    private const DEFAULT_CURRENCY = ['currency_code' => 'BDT', 'currency_symbol' => '৳'];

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

        foreach (self::DEFAULT_CURRENCY as $key => $default) {
            $s[$key] = filled($s[$key]) ? $s[$key] : $default;
        }

        return view('settings::general', compact('s'));
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60', 'regex:/^[0-9+()\-.\s]{5,60}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'currency_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'currency_symbol' => ['nullable', 'string', 'max:10'],
        ], [
            'phone.regex' => __('a10.phone_format'),
            'currency_code.regex' => __('a10.currency_code_format'),
        ]);

        if (filled($data['currency_code'] ?? null)) {
            $data['currency_code'] = strtoupper($data['currency_code']);
        }

        $oldName = (string) $settings->get('school_name', '');

        $settings->setMany($data, 'general');

        $this->followToWebsite($oldName, (string) $data['school_name']);

        return redirect()->route('settings.general')->with('status', __('a10.settings_saved'));
    }

    /**
     * The admin sidebar shows the website's name (Builder > Site settings). While the two
     * were the same name - the default on a fresh install - a rename here carries over, so
     * the school's new name shows up in the shell. A school that deliberately gave its
     * website a different name keeps it.
     */
    private function followToWebsite(string $oldName, string $newName): void
    {
        // refresh(): a row created a moment ago by current() has no column defaults loaded yet.
        $site = SiteSetting::current()->refresh();

        if ($site->site_name === $oldName || $site->site_name === 'EasySchool') {
            $site->update(['site_name' => mb_substr($newName, 0, 255)]);
        }
    }
}
