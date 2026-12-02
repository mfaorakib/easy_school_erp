<?php

namespace Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Payroll\Services\ExtraPayRates;

/** The rate card for extra-duty pay: what the school pays per exam-duty shift, proxy class, notebook check, extra-class hour, overtime hour. 0 = not paid. */
class ExtraRateController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.edit'),
        ];
    }

    public function __construct(private readonly ExtraPayRates $rates) {}

    public function edit()
    {
        return view('payroll::extras.rates', [
            'rates' => $this->rates->all(),
            'basis' => $this->rates->notebookBasis(),
            'names' => array_keys(ExtraPayRates::RATES),
            'max' => ExtraPayRates::MAX_RATE,
        ]);
    }

    public function update(Request $request)
    {
        $rules = ['notebook_basis' => ['required', Rule::in([ExtraPayRates::BASIS_RECORD, ExtraPayRates::BASIS_STUDENT])]];
        foreach (array_keys(ExtraPayRates::RATES) as $name) {
            $rules[$name] = ['required', 'numeric', 'min:0', 'max:'.ExtraPayRates::MAX_RATE, 'decimal:0,2'];
        }

        $this->rates->save($request->validate($rules));

        return redirect()->route('payroll.extra-rates.edit')->with('status', __('p8.rates_saved'));
    }
}
