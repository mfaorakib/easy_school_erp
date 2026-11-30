<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeeType;

class FeeMasterController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.masters.view', only: ['index']),
            new Middleware('permission:fees.masters.create', only: ['create', 'store']),
            new Middleware('permission:fees.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:fees.masters.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        $masters = FeeMaster::with(['group', 'type', 'schoolClass'])->latest()->get();

        return view('fees::masters.index', compact('masters'));
    }

    public function create()
    {
        return view('fees::masters.form', $this->formData(new FeeMaster));
    }

    public function store(Request $request)
    {
        FeeMaster::create($this->validated($request));

        return redirect()->route('fees.masters.index')->with('status', 'Fee created.');
    }

    public function edit(FeeMaster $master)
    {
        return view('fees::masters.form', $this->formData($master));
    }

    public function update(Request $request, FeeMaster $master)
    {
        $master->update($this->validated($request, $master));

        return redirect()->route('fees.masters.index')->with('status', 'Fee updated.');
    }

    public function destroy(FeeMaster $master)
    {
        // Deleting a master that students have already paid against used to
        // orphan its assignments: balance() then read a NULL master, silently
        // reported due = 0 and the collect page 500'd. Money that has been
        // collected must keep its fee definition, so refuse instead.
        $paidCount = FeePayment::whereIn(
            'fee_assignment_id',
            FeeAssignment::where('fee_master_id', $master->id)->select('id')
        )->count();

        if ($paidCount > 0) {
            return redirect()->route('fees.masters.index')
                ->withErrors(['master' => 'This fee has collected payments and cannot be deleted. Deactivate it instead.']);
        }

        // No payments: drop the now-meaningless assignments with it so none
        // are left pointing at a missing master.
        DB::transaction(function () use ($master) {
            FeeAssignment::where('fee_master_id', $master->id)->delete();
            $master->delete();
        });

        return redirect()->route('fees.masters.index')->with('status', 'Fee deleted.');
    }

    private function formData(FeeMaster $master): array
    {
        return [
            'master' => $master,
            'groups' => FeeGroup::where('is_active', true)->orderBy('name')->get(),
            'types' => FeeType::where('is_active', true)->orderBy('name')->get(),
            'classes' => SchoolClass::active()->orderBy('name')->get(),
        ];
    }

    /** `$master` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?FeeMaster $master = null): array
    {
        // Columns are decimal(12,2); the ceiling keeps a typo from reaching the
        // database as an out-of-range value (which surfaced as a 500).
        $data = $request->validate([
            'fee_group_id' => ['required', 'integer', 'exists:fee_groups,id'],
            'fee_type_id' => ['required', 'integer', 'exists:fee_types,id'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
            // A fee of zero charges nobody anything and only clutters every ledger.
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'due_date' => ['nullable', 'date'],
            'fine_type' => ['required', 'in:none,percentage,fixed'],
            'fine_value' => ['nullable', 'numeric', 'min:0', 'max:9999999.99',
                // A percentage over 100 would fine a student more than the fee itself.
                Rule::when($request->input('fine_type') === 'percentage', ['max:100'])],
        ]);

        // The same group + type + class twice would bill every student twice
        // for one fee, so refuse to define it a second time.
        $duplicate = FeeMaster::query()
            ->where('fee_group_id', $data['fee_group_id'])
            ->where('fee_type_id', $data['fee_type_id'])
            ->when(
                ($data['class_id'] ?? null) !== null,
                fn ($q) => $q->where('class_id', $data['class_id']),
                fn ($q) => $q->whereNull('class_id'),
            )
            ->when($master, fn ($q) => $q->whereKeyNot($master->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'fee_type_id' => 'This fee already exists for the same group and class. Edit the existing one instead.',
            ]);
        }

        return $data;
    }
}
