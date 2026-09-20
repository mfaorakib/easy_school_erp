<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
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
        $master->update($this->validated($request));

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
            'master'  => $master,
            'groups'  => FeeGroup::where('is_active', true)->orderBy('name')->get(),
            'types'   => FeeType::where('is_active', true)->orderBy('name')->get(),
            'classes' => SchoolClass::active()->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'fee_group_id' => ['required', 'integer', 'exists:fee_groups,id'],
            'fee_type_id'  => ['required', 'integer', 'exists:fee_types,id'],
            'class_id'     => ['nullable', 'integer', 'exists:classes,id'],
            'amount'       => ['required', 'numeric', 'min:0'],
            'due_date'     => ['nullable', 'date'],
            'fine_type'    => ['required', 'in:none,percentage,fixed'],
            'fine_value'   => ['nullable', 'numeric', 'min:0'],
        ]);
    }
}
