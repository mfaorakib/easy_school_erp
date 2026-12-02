<?php

namespace Modules\HumanResource\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\HumanResource\Models\ResignationApplication;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\ResignationService;

/**
 * Resignation applications. Staff submit them from the Staff Portal; HR can also
 * file one on a staff member's behalf, edit a pending one, and approve / reject.
 */
class ResignationController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:hr.view', only: ['index', 'show']),
            new Middleware('permission:hr.create', only: ['create', 'store']),
            new Middleware('permission:hr.edit', only: ['edit', 'update', 'review']),
            new Middleware('permission:hr.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return ResignationApplication::class;
    }

    protected function trashName(Model $model): string
    {
        return __('a2.resignation_of', ['name' => $model->staff?->displayName() ?? '#'.$model->staff_id]);
    }

    public function index(Request $request)
    {
        $status = $request->query('status');

        $resignations = $this->scopeTrash(ResignationApplication::query()->with(['staff', 'reviewer']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'reason']))
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("status = 'pending' desc")
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('humanresource::resignations.index', compact('resignations'));
    }

    public function show(ResignationApplication $resignation)
    {
        $resignation->load(['staff.designation', 'staff.department', 'reviewer']);

        return view('humanresource::resignations.show', compact('resignation'));
    }

    public function create()
    {
        return view('humanresource::resignations.form', [
            'resignation' => new ResignationApplication,
            'staffOptions' => $this->eligibleStaff(),
        ]);
    }

    public function store(Request $request, ResignationService $service)
    {
        $data = $this->validated($request);

        $service->apply((int) $data['staff_id'], $data['intended_last_day'], $data['reason'] ?? null);

        return redirect()->route('hr.resignations.index')->with('status', __('a2.resignation_filed'));
    }

    public function edit(ResignationApplication $resignation)
    {
        if (! $this->isPending($resignation)) {
            return redirect()->route('hr.resignations.show', $resignation)->with('error', __('a2.resignation_locked'));
        }

        return view('humanresource::resignations.form', [
            'resignation' => $resignation,
            'staffOptions' => $this->eligibleStaff($resignation->staff_id),
        ]);
    }

    public function update(Request $request, ResignationApplication $resignation)
    {
        if (! $this->isPending($resignation)) {
            return redirect()->route('hr.resignations.show', $resignation)->with('error', __('a2.resignation_locked'));
        }

        $data = $request->validate([
            'intended_last_day' => $this->dayRules($resignation->staff),
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $resignation->update($data);

        return redirect()->route('hr.resignations.index')->with('status', __('a2.resignation_updated'));
    }

    public function review(Request $request, ResignationApplication $resignation, ResignationService $service)
    {
        $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $service->review($resignation, $request->status, $request->review_note);
        } catch (ValidationException $e) {
            // Already reviewed / the staff member has already left: say so where the reviewer is.
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('hr.resignations.index')
            ->with('status', __('a2.resignation_'.$request->status));
    }

    public function destroy(ResignationApplication $resignation)
    {
        if ($resignation->status === ResignationApplication::STATUS_APPROVED) {
            return back()->with('error', __('a2.resignation_approved_keep'));
        }

        $resignation->delete();

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($resignation)]));
    }

    /** An approved resignation ended someone's employment — it is part of their record, not removable. */
    protected function bulkDelete(Model $model): void
    {
        if ($model->status !== ResignationApplication::STATUS_APPROVED) {
            $model->delete();
        }
    }

    private function isPending(ResignationApplication $resignation): bool
    {
        return $resignation->status === ResignationApplication::STATUS_PENDING;
    }

    /** Active staff with no resignation already waiting or approved (the one being edited stays listed). */
    private function eligibleStaff(?int $keepId = null)
    {
        $busy = ResignationApplication::whereIn('status', ['pending', 'approved'])
            ->when($keepId, fn ($q) => $q->where('staff_id', '!=', $keepId))
            ->pluck('staff_id');

        return Staff::where(fn ($q) => $q->where('is_active', true)->when($keepId, fn ($q2) => $q2->orWhere('id', $keepId)))
            ->whereNotIn('id', $busy)
            ->orderBy('full_name')
            ->pluck('full_name', 'id');
    }

    private function validated(Request $request): array
    {
        $staff = $request->filled('staff_id') ? Staff::find($request->integer('staff_id')) : null;

        return $request->validate([
            'staff_id' => ['required', 'integer', 'exists:staff,id'],
            'intended_last_day' => $this->dayRules($staff),
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /** Last working day: from today, never before the person joined, and within a year (no 2090). */
    public static function dayRules(?Staff $staff): array
    {
        $rules = ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->toDateString()];

        if ($staff?->date_of_joining) {
            $rules[] = 'after_or_equal:'.$staff->date_of_joining->toDateString();
        }

        return $rules;
    }
}
