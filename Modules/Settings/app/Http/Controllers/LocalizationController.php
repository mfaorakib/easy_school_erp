<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Settings\Services\SettingsService;

class LocalizationController extends Controller implements HasMiddleware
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
        $s = $settings->values(['timezone', 'date_format', 'default_language']);
        $s['weekend_days'] = $settings->getArray('weekend_days');

        return view('settings::localization', [
            's' => $s,
            'timezones' => collect($settings->timezones())->mapWithKeys(fn ($tz) => [$tz => $tz])->all(),
            'dateFormats' => collect($settings->dateFormats())->map(fn ($sample, $fmt) => $fmt.' — '.$sample)->all(),
            'weekDays' => collect($settings->weekDays())->mapWithKeys(fn ($d) => [$d => ucfirst($d)])->all(),
            'locales' => collect(config('locales.available'))->map(fn ($meta) => $meta['name'])->all(),
        ]);
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'timezone' => ['required', 'string', 'timezone'],
            // Only a format the form offers: an unknown one used to be saved as-is and
            // then printed on every date.
            'date_format' => ['required', 'string', Rule::in(array_keys($settings->dateFormats()))],
            'default_language' => ['required', 'string', Rule::in(array_keys(config('locales.available')))],
            // A school week has at least one working day and at least one day off.
            'weekend_days' => ['required', 'array', 'min:1', 'max:6'],
            'weekend_days.*' => ['string', 'distinct', Rule::in($settings->weekDays())],
        ], [
            'weekend_days.required' => __('a10.weekend_range'),
            'weekend_days.min' => __('a10.weekend_range'),
            'weekend_days.max' => __('a10.weekend_range'),
        ]);

        $settings->setMany([
            'timezone' => $data['timezone'],
            'date_format' => $data['date_format'],
            'default_language' => $data['default_language'],
            'weekend_days' => $data['weekend_days'],
        ], 'localization');

        return redirect()->route('settings.localization')->with('status', __('a10.settings_saved'));
    }
}
