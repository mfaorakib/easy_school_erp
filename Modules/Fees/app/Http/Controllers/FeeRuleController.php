<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Services\FeeRules;

/**
 * "Fee rules": the school-wide switches that change how fees are worked out. Today one:
 * Automatic late fines (off by default — fines are imposed on specific students instead).
 */
class FeeRuleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.masters.edit'),
        ];
    }

    public function __construct(private readonly FeeRules $rules) {}

    public function edit()
    {
        return view('fees::rules.edit', [
            'autoLateFine' => $this->rules->autoLateFine(),
            'storedFines' => $this->rules->structuresWithStoredFine(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['auto_late_fine' => ['required', 'boolean']]);

        $this->rules->setAutoLateFine((bool) $data['auto_late_fine']);

        return redirect()->route('fees.rules.edit')->with('status', __('p12.rules_saved'));
    }
}
