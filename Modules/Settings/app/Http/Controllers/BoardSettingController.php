<?php

namespace Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Settings\Services\SettingsService;

/**
 * The school's education-board identity: EIIN, which board it sits under, its
 * centre/school code and registration details.
 *
 * These are printed on transcripts and included in every board data export, so
 * they belong in one place the whole app reads rather than being retyped per
 * document. Kept as settings (not a table) because a school has exactly one set.
 */
class BoardSettingController extends Controller implements HasMiddleware
{
    /** The public boards a Bangladeshi school registers under. */
    public const BOARDS = [
        'dhaka', 'rajshahi', 'comilla', 'jessore', 'chittagong',
        'barisal', 'sylhet', 'dinajpur', 'mymensingh', 'madrasah', 'technical',
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.view', only: ['edit']),
            new Middleware('permission:settings.manage', only: ['update']),
        ];
    }

    public function edit(SettingsService $settings)
    {
        return view('settings::board', [
            's' => $settings->values(['eiin', 'board', 'school_code', 'centre_name', 'centre_code', 'registration_prefix']),
            'boards' => collect(self::BOARDS)->mapWithKeys(fn ($b) => [$b => __('ui.board_'.$b)])->all(),
        ]);
    }

    public function update(Request $request, SettingsService $settings)
    {
        $request->validate([
            // EIIN is the ministry's 6-digit institution number; digits only so a
            // typo'd letter can't reach a board submission.
            'eiin' => ['nullable', 'digits_between:4,10'],
            'board' => ['nullable', 'string', Rule::in(self::BOARDS)],
            'school_code' => ['nullable', 'string', 'max:20'],
            'centre_name' => ['nullable', 'string', 'max:150'],
            'centre_code' => ['nullable', 'string', 'max:20'],
            'registration_prefix' => ['nullable', 'string', 'max:20'],
        ]);

        $settings->setMany($request->only(
            'eiin',
            'board',
            'school_code',
            'centre_name',
            'centre_code',
            'registration_prefix',
        ), 'board');

        return redirect()->route('settings.board')->with('status', __('a10.settings_saved'));
    }
}
