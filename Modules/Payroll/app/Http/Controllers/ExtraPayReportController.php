<?php

namespace Modules\Payroll\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use App\Support\TableExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\StaffExtraPayment;
use Modules\Payroll\Services\ExtraPayService;

/**
 * Reports on extra-duty pay: one line per staff member for a date range (with export), and a printable /
 * PDF statement for one staff member — every row, what was paid, what is still owed.
 */
class ExtraPayReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view'),
        ];
    }

    public function __construct(private readonly ExtraPayService $service) {}

    public function report(Request $request)
    {
        [$from, $to] = $this->range($request);

        $rows = $this->perStaff($request, $from, $to)
            ->paginate(TableQuery::perPage($request))->withQueryString();

        $staff = Staff::withTrashed()->whereIn('id', $rows->getCollection()->pluck('staff_id'))->get()->keyBy('id');

        $totals = $this->base($from, $to)->selectRaw(
            "COALESCE(SUM(amount),0) as total,
             COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END),0) as pending,
             COALESCE(SUM(CASE WHEN status = 'in_payslip' THEN amount ELSE 0 END),0) as in_payslip,
             COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END),0) as paid"
        )->first();

        return view('payroll::extras.report', [
            'rows' => $rows, 'staff' => $staff, 'totals' => $totals, 'from' => $from, 'to' => $to,
        ]);
    }

    public function reportExport(Request $request, string $format, TableExporter $exporter)
    {
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);
        [$from, $to] = $this->range($request);

        $rows = $this->perStaff($request, $from, $to)->limit(5000)->get();
        $staff = Staff::withTrashed()->whereIn('id', $rows->pluck('staff_id'))->get()->keyBy('id');
        $m = fn ($v) => number_format((float) $v, 2, '.', '');

        return $exporter->{$format}(__('p8.extra_report'), [
            __('ui.staff'), __('p8.kind_exam_duty'), __('p8.kind_proxy_class'), __('p8.kind_notebook_check'), __('p8.col_other_kinds'),
            __('ui.total'), __('p8.status_pending'), __('p8.status_in_payslip'), __('p8.status_paid'),
        ], $rows->map(fn ($r) => [
            $staff->get($r->staff_id)?->full_name ?? '#'.$r->staff_id,
            $m($r->exam_duty), $m($r->proxy_class), $m($r->notebook_check), $m($r->other_kinds),
            $m($r->total), $m($r->pending), $m($r->in_payslip), $m($r->paid),
        ])->all());
    }

    /** One staff member's statement of extra-duty pay: printable, and a PDF with ?format=pdf. */
    public function statement(Request $request, int $staff)
    {
        $member = Staff::withTrashed()->with('designation')->findOrFail($staff);
        [$from, $to] = $this->range($request);

        $summary = $this->service->summaryFor($member->id, $from, $to, 0);
        $rows = StaffExtraPayment::forStaff($member->id)->between($from, $to)
            ->where('status', '!=', StaffExtraPayment::STATUS_CANCELLED)
            ->orderBy('pay_date')->orderBy('id')->limit(1000)->get();

        $data = [
            'member' => $member, 'summary' => $summary, 'rows' => $rows, 'from' => $from, 'to' => $to,
            'title' => __('p8.statement_title', ['name' => $member->full_name]),
            'backUrl' => route('payroll.extras.report', array_filter(['from' => $from, 'to' => $to])),
        ];

        if ($request->query('format') === 'pdf') {
            return response(BanglaPdf::raw(view('payroll::extras.statement', $data + ['pdf' => true])->render()), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="extra-pay-'.$member->id.'.pdf"',
            ]);
        }

        return view('payroll::extras.statement', $data + ['pdf' => false]);
    }

    /** Rows that count: everything not cancelled and not in the trash, inside the dates. */
    private function base(?string $from, ?string $to): Builder
    {
        return StaffExtraPayment::query()->between($from, $to)->where('status', '!=', StaffExtraPayment::STATUS_CANCELLED);
    }

    /** One line per staff member. */
    private function perStaff(Request $request, ?string $from, ?string $to): Builder
    {
        return $this->base($from, $to)
            ->when($request->integer('staff_id'), fn ($q, $v) => $q->where('staff_id', $v))
            ->selectRaw(
                "staff_id, COUNT(*) as n, SUM(amount) as total,
                 SUM(CASE WHEN kind = 'exam_duty' THEN amount ELSE 0 END) as exam_duty,
                 SUM(CASE WHEN kind = 'proxy_class' THEN amount ELSE 0 END) as proxy_class,
                 SUM(CASE WHEN kind = 'notebook_check' THEN amount ELSE 0 END) as notebook_check,
                 SUM(CASE WHEN kind NOT IN ('exam_duty','proxy_class','notebook_check') THEN amount ELSE 0 END) as other_kinds,
                 SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) as pending,
                 SUM(CASE WHEN status = 'in_payslip' THEN amount ELSE 0 END) as in_payslip,
                 SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as paid"
            )
            ->groupBy('staff_id')
            ->orderByDesc('total');
    }

    /** @return array{0:?string, 1:?string} */
    private function range(Request $request): array
    {
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;

        return [$date($request->query('from')), $date($request->query('to'))];
    }
}
