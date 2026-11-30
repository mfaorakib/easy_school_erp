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
        // The stored key itself never goes to the browser - only whether one
        // exists - so it can't be read off the page source, a screenshot or a
        // shoulder. Leaving the field blank on save keeps the saved key.
        return view('questionbank::settings.edit', ['s' => [
            'has_gemini_api_key' => filled($settings->get('qb_gemini_api_key', '')),
            'qb_gemini_model' => $settings->get('qb_gemini_model', 'gemini-2.0-flash'),
        ]]);
    }

    public function update(Request $request, SettingsService $settings)
    {
        $data = $request->validate([
            'qb_gemini_api_key' => ['nullable', 'string', 'max:255', 'regex:/^\S+$/'],
            'remove_gemini_api_key' => ['nullable', 'boolean'],
            'qb_gemini_model' => ['required', 'string', 'max:100'],
        ], [
            'qb_gemini_api_key.regex' => 'The API key must not contain spaces.',
        ]);

        $pairs = ['qb_gemini_model' => $data['qb_gemini_model']];

        if ($request->boolean('remove_gemini_api_key')) {
            $pairs['qb_gemini_api_key'] = '';
        } elseif (filled($data['qb_gemini_api_key'] ?? null)) {
            $pairs['qb_gemini_api_key'] = $data['qb_gemini_api_key'];
        }

        $settings->setMany($pairs, 'question_bank');

        return redirect()->route('qb.settings.edit')->with('status', 'Settings saved.');
    }
}
