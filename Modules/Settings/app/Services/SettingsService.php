<?php

namespace Modules\Settings\Services;

use App\Support\School;
use Modules\Foundation\Models\Setting;
use Modules\Foundation\Services\SettingService;

/**
 * Read/write the shared key/value settings store (Foundation's `settings` table),
 * grouped by area. Array values (e.g. weekend days) are stored as type=json.
 */
class SettingsService
{
    /** All key => value pairs in a group. */
    public function group(string $group): array
    {
        return Setting::where('group', $group)->get()
            ->mapWithKeys(fn ($s) => [$s->key => $s->typedValue()])
            ->all();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $row = Setting::where('key', $key)->first();

        return $row ? $row->typedValue() : $default;
    }

    /**
     * Several settings by key, whatever group they were seeded under (the seeder
     * files the currency under "localization", the form saves it under "general").
     *
     * @param  list<string>  $keys
     * @return array<string,mixed> key => value (null when never saved)
     */
    public function values(array $keys): array
    {
        $rows = Setting::whereIn('key', $keys)->get()->keyBy('key');

        return collect($keys)->mapWithKeys(fn ($k) => [$k => $rows->get($k)?->typedValue()])->all();
    }

    /** Upsert many key => value pairs into a group. */
    public function setMany(array $pairs, string $group): void
    {
        foreach ($pairs as $key => $value) {
            $isArray = is_array($value);
            Setting::updateOrCreate(
                ['key' => $key],
                [
                    'group' => $group,
                    'type' => $isArray ? 'json' : 'string',
                    'value' => $isArray ? json_encode(array_values($value)) : $value,
                ],
            );
        }

        // The shared settings map (SettingService, used by the printed documents
        // and mail configuration) is cached forever and School::name() memoises,
        // so a saved change never showed until the cache was cleared by hand.
        app(SettingService::class)->flush();
        School::flush();
    }

    public function getArray(string $key, array $default = []): array
    {
        $value = $this->get($key);

        return is_array($value) ? $value : $default;
    }

    // --------------------------------------------------------- option lists

    /** A short, common timezone list for the localization form. */
    public function timezones(): array
    {
        return [
            'UTC', 'Asia/Dhaka', 'Asia/Kolkata', 'Asia/Karachi', 'Asia/Riyadh',
            'Asia/Dubai', 'Asia/Kuala_Lumpur', 'Asia/Jakarta', 'Europe/London',
            'America/New_York', 'America/Los_Angeles',
        ];
    }

    /** Supported date formats (PHP format => sample). */
    public function dateFormats(): array
    {
        return [
            'd M Y' => date('d M Y'),
            'd/m/Y' => date('d/m/Y'),
            'm/d/Y' => date('m/d/Y'),
            'Y-m-d' => date('Y-m-d'),
            'd-m-Y' => date('d-m-Y'),
        ];
    }

    public function weekDays(): array
    {
        return ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'];
    }
}
