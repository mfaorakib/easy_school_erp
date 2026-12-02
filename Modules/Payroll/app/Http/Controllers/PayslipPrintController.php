<?php

namespace Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Support\PayslipListFilter;

/**
 * Print MANY payslips at once — one per page, or two per A4 page — as a print page or a PDF.
 *
 * Two ways to say which payslips:
 *   ids      the rows ticked on the Payslips list (POST — a tick list does not fit a URL)
 *   filtered everything the list's current filters match (GET: ?period, status, q)
 *
 * Each payslip is rendered by the SAME partial as the single payslip page (every figure is the stored
 * one — nothing is recomputed). Deleted payslips are never printed; they are counted and the user is
 * told how many were left out. Viewing payslips is `payroll.view`, so that is what printing needs.
 * At most CAP payslips per print.
 */
class PayslipPrintController extends Controller implements HasMiddleware
{
    public const CAP = 300;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view'),
        ];
    }

    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'scope' => ['nullable', 'in:ids,filtered'],
            'ids' => ['nullable', 'array', 'max:'.self::CAP],
            'ids.*' => ['integer'],
            'layout' => ['nullable', 'in:1,2'],
            'format' => ['nullable', 'in:html,pdf'],
            'q' => ['nullable', 'string', 'max:100'],
            'period' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'string', 'max:20'],
        ]);

        // The filter helper reads the query string (as the list does); a filter posted in the body counts too.
        $request->query->add($request->only(PayslipListFilter::KEYS));

        $scope = $data['scope'] ?? (array_key_exists('ids', $data) ? 'ids' : 'filtered');
        $layout = ($data['layout'] ?? '1') === '2' ? '2' : '1';

        if ($scope === 'ids') {
            $ids = array_values(array_unique(array_map('intval', $data['ids'] ?? [])));
            $constrain = fn (Builder $q) => $q->whereKey($ids);
            $requested = count($ids);
            $form = ['method' => 'POST', 'action' => route('payroll.payslips.print'), 'fields' => array_merge([['scope', 'ids']], array_map(fn ($id) => ['ids[]', $id], $ids))];
        } else {
            $constrain = fn (Builder $q) => PayslipListFilter::apply($q, $request);
            $requested = null;
            $fields = [['scope', 'filtered']];
            foreach (PayslipListFilter::KEYS as $key) {
                if ($request->filled($key)) {
                    $fields[] = [$key, (string) $request->query($key)];
                }
            }
            $form = ['method' => 'GET', 'action' => route('payroll.payslips.print'), 'fields' => $fields];
        }

        $total = $constrain(Payslip::query())->count();
        $payslips = $constrain(Payslip::query())
            // A payslip outlives its staff member: a deleted one still prints its name.
            ->with(['items', 'staff' => fn ($q) => $q->withTrashed()->with(['user', 'designation', 'department'])])
            ->orderByDesc('period')->orderBy('id')
            ->limit(self::CAP)
            ->get();
        $trashed = $constrain(Payslip::onlyTrashed())->count();
        $missing = $requested === null ? 0 : max(0, $requested - $payslips->count() - $trashed);

        $notes = [['text' => __('p3.payslips_count', ['n' => number_format($payslips->count())])]];
        if ($trashed > 0) {
            $notes[] = ['text' => __('p3.trashed_skipped', ['n' => number_format($trashed)]), 'warn' => true];
        }
        if ($missing > 0) {
            $notes[] = ['text' => __('p3.payslips_unavailable_skipped', ['n' => number_format($missing)]), 'warn' => true];
        }
        if ($total > self::CAP) {
            $notes[] = ['text' => __('p3.payslips_capped_note', ['cap' => self::CAP, 'total' => number_format($total)]), 'warn' => true];
        }

        $view = view('payroll::payslips.print', [
            'payslips' => $payslips,
            'layout' => $layout,
            'title' => __('p3.payslips_title'),
            'backUrl' => route('payroll.payslips.index', $request->only(PayslipListFilter::KEYS)),
            'form' => $form,
            'notes' => $notes,
            'pdf' => false,
        ]);

        if (($data['format'] ?? null) === 'pdf') {
            // 300 pages of mPDF is heavy: give this one web request room (a CLI run — tests, queue — is already unlimited
            // and must stay so: set_time_limit() there would cap the whole process).
            if (! app()->runningInConsole()) {
                @set_time_limit(300);
                @ini_set('memory_limit', '768M');
            }

            return response(BanglaPdf::raw($view->with('pdf', true)->render()), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="payslips-'.now()->format('Ymd-His').'.pdf"',
            ]);
        }

        return $view;
    }
}
