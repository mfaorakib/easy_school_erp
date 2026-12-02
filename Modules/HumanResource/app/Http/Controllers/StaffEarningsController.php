<?php

namespace Modules\HumanResource\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\Profile\EarningsTab;
use Modules\Payroll\Models\Payslip;

/**
 * The money side of a staff profile that lives on its own pages: the printable / PDF earnings statement
 * of a chosen period (for a loan or a tax return) and a read-only payslip of ANY session (the Payroll
 * module's own payslip page only finds payslips of the running session).
 *
 * Both need the staff profile (hr.view) AND payroll.view — the same rule as the Earnings tab.
 */
class StaffEarningsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:hr.view'),
            new Middleware('permission:payroll.view'),
        ];
    }

    /** `?from=&to=` (Y-m-d, either may be empty = open), `?format=pdf` (+ `&download=1` to save the file). */
    public function statement(Request $request, Staff $staff)
    {
        $from = EarningsTab::date($request->query('from'));
        $to = EarningsTab::date($request->query('to'));

        // A reversed range is a typo: read it the way it was meant.
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $staff->load(['designation', 'department']);

        $data = EarningsTab::statement($staff, $from, $to) + [
            'staff' => $staff,
            'title' => __('p11.statement_title', ['name' => $staff->displayName()]),
            'backUrl' => route('hr.staff.show', ['staff' => $staff, 'tab' => 'earnings']),
        ];

        if ($request->query('format') === 'pdf') {
            $pdf = BanglaPdf::raw(view('humanresource::staff.profile.statement', $data + ['pdf' => true])->render());
            $name = 'earnings-statement-'.$staff->id.'.pdf';

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$name.'"',
            ]);
        }

        return view('humanresource::staff.profile.statement', $data + ['pdf' => false]);
    }

    /** One payslip of this staff member, whichever session it belongs to. */
    public function payslip(Staff $staff, int $payslip)
    {
        $slip = Payslip::allYears()->where('staff_id', $staff->id)->with('items')->findOrFail($payslip);
        $slip->setRelation('staff', $staff->load(['designation', 'department']));

        return view('humanresource::staff.profile.payslip', ['staff' => $staff, 'payslip' => $slip]);
    }
}
