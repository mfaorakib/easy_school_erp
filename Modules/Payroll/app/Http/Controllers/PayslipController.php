<?php

namespace Modules\Payroll\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Accounting\Http\Controllers\Concerns\GuardsBulkDelete;
use Modules\Accounting\Models\BankAccount;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Services\PayrollService;
use Modules\Payroll\Support\PayslipListFilter;

/**
 * Payslips.
 *
 * A PAID payslip is a money row: its salary-advance recovery is committed and its
 * expense is in the books, so it cannot be deleted (View only). A generated
 * payslip has moved no money, so it can be trashed and restored freely.
 */
class PayslipController extends Controller implements HasMiddleware
{
    use GuardsBulkDelete;
    use ManagesTrash { bulk as protected trashBulk; }

    /** Editing / paying a payslip needs `payroll.edit`; trashing, restoring and deleting one for good needs `payroll.delete`. */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view', only: ['index', 'show', 'bankAdvice']),
            new Middleware('permission:payroll.edit', only: ['edit', 'update', 'markPaid', 'bulkPay']),
            new Middleware('permission:payroll.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Payslip::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->staff?->displayName() ?? '#'.$model->staff_id).' — '.$model->period;
    }

    public function index(Request $request)
    {
        $period = $request->input('period');
        $status = $request->input('status');

        $payslips = $this->scopeTrash(Payslip::with('staff'), $request)
            ->tap(fn ($q) => PayslipListFilter::apply($q, $request))   // shared with "print everything that matches"
            ->orderByDesc('period')
            ->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $periods = Payslip::select('period')->distinct()->orderByDesc('period')->pluck('period');

        return view('payroll::payslips.index', [
            'payslips' => $payslips,
            'periods' => $periods->mapWithKeys(fn ($p) => [$p => $p])->all(),
            'period' => $period,
            'status' => $status,
            'bankAccounts' => $this->bankOptions(),
        ]);
    }

    public function show(Payslip $payslip)
    {
        // A payslip outlives its staff member (who may have left and been deleted): still show who it was for.
        $payslip->load(['items', 'staff' => fn ($q) => $q->withTrashed()->with(['user', 'designation', 'department'])]);

        return view('payroll::payslips.show', [
            'payslip' => $payslip,
            'bankAccounts' => $this->bankOptions(),
        ]);
    }

    public function edit(Payslip $payslip)
    {
        $payslip->load('staff');

        return view('payroll::payslips.form', compact('payslip'));
    }

    /** The amounts on a payslip are a snapshot of the month it was generated for and are never edited; the note is. */
    public function update(Request $request, Payslip $payslip)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        $payslip->update($data);

        return redirect()->route('payroll.payslips.show', $payslip)->with('status', __('a3.payslip_updated'));
    }

    public function markPaid(Request $request, Payslip $payslip, PayrollService $payroll)
    {
        $data = $request->validate([
            'payment_method' => ['nullable', Rule::in(['cash', 'bank', 'cheque'])],
            'bank_account_id' => [
                Rule::requiredIf($request->input('payment_method') === 'bank'), 'nullable', 'integer',
                Rule::exists('bank_accounts', 'id')->whereNull('deleted_at'),
            ],
        ], [
            'bank_account_id.required' => __('a3.choose_bank_account'),
        ]);

        $payroll->markPaid(
            $payslip,
            $data['payment_method'] ?? 'cash',
            null,
            ($data['payment_method'] ?? 'cash') === 'bank' ? ($data['bank_account_id'] ?? null) : null,
        );

        return redirect()->route('payroll.payslips.show', $payslip)->with('status', __('a3.marked_paid'));
    }

    public function destroy(Payslip $payslip): RedirectResponse
    {
        if ($reason = $this->deleteBlocker($payslip)) {
            return redirect()->route('payroll.payslips.index')->with('error', $reason);
        }

        $payslip->delete();

        return redirect()->route('payroll.payslips.index')->with('status', __('kit.trashed', ['name' => $this->trashName($payslip->load('staff'))]));
    }

    /** Bulk delete keeps the paid-payslip rule: those are skipped and counted. */
    public function bulk(Request $request): RedirectResponse
    {
        return $this->guardedBulk($request, fn () => $this->trashBulk($request));
    }

    /**
     * A paid payslip has already committed its salary-advance recovery
     * (incremented recovered_amount on the advances) and posted its expense
     * to accounting. Deleting it would leave the advance showing repaid
     * while the recovering payslip is gone — silently desyncing what the
     * staff still owes. Only unpaid (generated) payslips may be deleted.
     */
    protected function deleteBlocker(Model $model): ?string
    {
        return $model->isPaid() ? __('a3.payslip_paid_locked') : null;
    }

    public function bulkPay(Request $request, PayrollService $payroll)
    {
        // The bulk bar of the list posts the ticked rows as ids[]; payslip_ids[] is the older name.
        $request->merge(['ids' => $request->input('ids', $request->input('payslip_ids', []))]);

        $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'payment_method' => ['required', 'in:cash,bank'],
            'bank_account_id' => [
                Rule::requiredIf($request->input('payment_method') === 'bank'), 'nullable', 'integer',
                Rule::exists('bank_accounts', 'id')->whereNull('deleted_at'),
            ],
            'paid_on' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
        ], [
            'ids.required' => __('kit.bulk_none'),
            'bank_account_id.required' => __('a3.choose_bank_account'),
        ]);

        $count = $payroll->bulkMarkPaid(
            $request->input('ids'),
            $request->input('payment_method'),
            $request->input('payment_method') === 'bank' ? $request->input('bank_account_id') : null,
            $request->input('paid_on'),
        );

        return redirect()->route('payroll.payslips.index', $request->only('period'))
            ->with('status', __('a3.n_marked_paid', ['n' => $count]));
    }

    public function bankAdvice(Request $request, PayrollService $payroll)
    {
        $period = $request->input('period') ?: now()->format('Y-m');
        $list = $payroll->bankAdviceList($period);

        return view('payroll::payslips.bank-advice', compact('list', 'period'));
    }

    private function bankOptions()
    {
        return BankAccount::active()->orderBy('bank_name')->get()
            ->mapWithKeys(fn ($b) => [$b->id => $b->bank_name.($b->account_name ? ' — '.$b->account_name : '')]);
    }
}
