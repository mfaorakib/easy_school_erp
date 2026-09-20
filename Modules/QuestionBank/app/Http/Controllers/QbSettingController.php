<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Settings\Services\SettingsService;

class QbSettingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['edit']),
            new Middleware('permission:qbank.edit', only: ['update']),
        ];
    }

    public function edit(SettingsService $settings)
    {
        return view('questionbank::settings.edit', ['s' => [
            'qb_gemini_api_key' => $settings->get('qb_gemini_api_key', ''),
            'qb_gemini_model'   => $settings->get('qb_gemini_model', 'gemini-2.0-flash'),
        ]]);
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'qb_gemini_api_key' => ['nullable', 'string', 'max:255'],
            'qb_gemini_model'   => ['required', 'string', 'max:100'],
        ]);

        $settings->setMany($data, 'question_bank');

        return redirect()->route('qb.settings.edit')->with('status', 'Settings saved.');
    }
}
