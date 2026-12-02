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
use Illuminate\Validation\ValidationException;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Services\SalaryAdvanceService;

/**
 * Salary advances — admin review. Staff request them from the Staff Portal.
 *
 * An approved advance is money paid out (and posted as an expense), so deleting
 * one takes that expense out of the books with it and restoring puts it back; one
 * that payslips have already started to recover cannot be deleted. No bulk delete.
 */
class SalaryAdvanceController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /** Editing / reviewing an advance needs `payroll.edit`; trashing, restoring and deleting one for good needs `payroll.delete`. */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payroll.view', only: ['index', 'show']),
            new Middleware('permission:payroll.edit', only: ['edit', 'update', 'review']),
            new Middleware('permission:payroll.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly SalaryAdvanceService $service) {}

    protected function trashModel(): string
    {
        return SalaryAdvance::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->staff?->displayName() ?? '#'.$model->staff_id).' — '.number_format((float) $model->amount, 2);
    }

    public function index(Request $request)
    {
        $status = $request->input('status');

        $advances = $this->scopeTrash(SalaryAdvance::query()->with(['staff', 'reviewer']), $request)
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'staff.staff_no', 'reason']))
            // Waiting-for-an-answer first, then newest.
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('payroll::advances.index', compact('advances', 'status'));
    }

    public function show(SalaryAdvance $advance)
    {
        $advance->load(['staff', 'reviewer']);

        return view('payroll::advances.show', [
            'advance' => $advance,
            'owed' => $this->service->outstandingFor($advance->staff_id),
            'limit' => $this->service->limitFor($advance->staff_id),
        ]);
    }

    public function edit(SalaryAdvance $advance)
    {
        $advance->load('staff');

        return view('payroll::advances.form', compact('advance'));
    }

    /** What an advance can still be corrected on: while pending its amount and reason, afterwards only the wording. */
    public function update(Request $request, SalaryAdvance $advance)
    {
        $rules = [
            'reason' => ['nullable', 'string', 'max:500'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ];
        if ($advance->status === SalaryAdvance::STATUS_PENDING) {
            $rules['amount'] = ['required', 'numeric', 'min:1', 'max:9999999.99', 'decimal:0,2'];
        }

        $data = $request->validate($rules);

        if (isset($data['amount'])) {
            $this->service->assertWithinLimit($advance->staff_id, (float) $data['amount'], countPending: true, exceptId: $advance->id);
        }

        $advance->update($data);

        return redirect()->route('payroll.advances.show', $advance)->with('status', __('a3.advance_updated'));
    }

    public function review(Request $request, SalaryAdvance $advance)
    {
        $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        // Approving twice would not post twice, but a decision once made is not flipped from here.
        if ($advance->status !== SalaryAdvance::STATUS_PENDING) {
            throw ValidationException::withMessages(['status' => __('a3.advance_already_decided')]);
        }

        $this->service->review($advance, $request->status, $request->review_note);

        return redirect()->route('payroll.advances.index')
            ->with('status', __('a3.advance_reviewed', ['status' => __('a3.status_'.$request->status)]));
    }

    public function destroy(SalaryAdvance $advance): RedirectResponse
    {
        if ($reason = $this->service->deleteBlocker($advance)) {
            return back()->with('error', $reason);
        }

        $name = $this->trashName($advance->load('staff'));
        $this->service->trash($advance);

        return redirect()->route('payroll.advances.index')->with('status', __('kit.trashed', ['name' => $name]));
    }

    public function restore(Request $request, $id): RedirectResponse
    {
        $advance = $this->trashQuery()->findOrFail($id);

        if ($advance->trashed()) {
            $this->service->restore($advance);
        }

        return back()->with('status', __('kit.restored', ['name' => $this->trashName($advance)]));
    }

    /** No bulk actions on money rows. */
    public function bulk(Request $request): RedirectResponse
    {
        return back()->with('error', __('a3.no_bulk_ledger'));
    }
}
