<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Services\FeeRules;
use Modules\Fees\Support\GuardedTrash;
use Modules\Fees\Support\PaymentChannel;

/**
 * The fee structure ("fee master"): group + type + class + amount + due date + late fine.
 * The late-fine fields exist only while the school has "Automatic late fines" switched on (Fees → Fee rules);
 * while it is off they are neither shown nor validated nor touched, so what is saved on a fee stays as it was.
 * Deleting one moves its (payment-free) assignments to the trash with it; Restore brings
 * them back — the rules live in FeeMaster's model events so a bulk action obeys them too.
 */
class FeeMasterController extends Controller implements HasMiddleware
{
    use GuardedTrash, ManagesTrash {
        GuardedTrash::restore insteadof ManagesTrash;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.masters.view', only: ['index', 'show']),
            new Middleware('permission:fees.masters.create', only: ['create', 'store']),
            new Middleware('permission:fees.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:fees.masters.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly FeeRules $rules) {}

    protected function trashModel(): string
    {
        return FeeMaster::class;
    }

    public function index(Request $request)
    {
        $masters = $this->scopeTrash(FeeMaster::query()->with(['group', 'type', 'schoolClass'])->withCount('assignments'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['type.name', 'group.name', 'schoolClass.name']))
            ->when($request->integer('fee_group_id'), fn ($q, $id) => $q->where('fee_group_id', $id))
            ->when($request->integer('fee_type_id'), fn ($q, $id) => $q->where('fee_type_id', $id))
            ->when($request->integer('class_id'), fn ($q, $id) => $q->where('class_id', $id))
            ->latest()
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::masters.index', [
            'masters' => $masters,
            'groups' => FeeGroup::orderBy('name')->pluck('name', 'id'),
            'types' => FeeType::orderBy('name')->pluck('name', 'id'),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'autoLateFine' => $this->rules->autoLateFine(),
        ]);
    }

    public function show(FeeMaster $master)
    {
        $master->load(['group', 'type', 'schoolClass']);
        $assignments = $master->assignments()->with('student')->latest('id')->paginate(10, pageName: 'students_page');

        return view('fees::masters.show', ['master' => $master, 'assignments' => $assignments, 'autoLateFine' => $this->rules->autoLateFine()]);
    }

    public function create()
    {
        return view('fees::masters.form', $this->formData(new FeeMaster(['fine_type' => 'none', 'fine_value' => 0])));
    }

    public function store(Request $request)
    {
        FeeMaster::create($this->validated($request));

        return redirect()->route('fees.masters.index')->with('status', __('a4.master_created'));
    }

    public function edit(FeeMaster $master)
    {
        return view('fees::masters.form', $this->formData($master));
    }

    public function update(Request $request, FeeMaster $master)
    {
        $master->update($this->validated($request, $master));

        return redirect()->route('fees.masters.index')->with('status', __('a4.master_updated'));
    }

    public function destroy(FeeMaster $master): RedirectResponse
    {
        // Money that has been collected must keep its fee definition (deleting the
        // master used to orphan its assignments and 500 the collect page): the model
        // refuses, and a master with no payments takes its assignments to the trash.
        try {
            $master->delete();
        } catch (QueryException $e) {
            return back()->with('error', __('a4.master_has_payments'));
        }

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($master)]));
    }

    protected function bulkDelete(Model $model): void
    {
        $model->delete(); // the model's own events refuse a fee with payments (a QueryException = "skipped")
    }

    /** Assignments and payments cascade-delete with a fee at the database level, so a fee with any payment history is never force-deleted. */
    protected function beforeForceDelete(Model $model): void
    {
        $paid = FeePayment::withTrashed()->whereIn(
            'fee_assignment_id',
            FeeAssignment::allYears()->withTrashed()->where('fee_master_id', $model->id)->select('id')
        )->exists();

        if ($paid) {
            throw PaymentChannel::inUse('fee has payments');
        }

        FeeAssignment::allYears()->onlyTrashed()->where('fee_master_id', $model->id)->get()->each->forceDelete();
    }

    private function trashLabel(Model $model): string
    {
        return trim(($model->type?->name ?? '').' · '.($model->group?->name ?? ''), ' ·');
    }

    protected function trashName(Model $model): string
    {
        $model->loadMissing(['type', 'group']);

        return $this->trashLabel($model) ?: '#'.$model->getKey();
    }

    private function formData(FeeMaster $master): array
    {
        return [
            'master' => $master,
            'autoLateFine' => $this->rules->autoLateFine(),
            'groups' => FeeGroup::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'types' => FeeType::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
        ];
    }

    /** `$master` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?FeeMaster $master = null): array
    {
        // Columns are decimal(12,2); the ceiling keeps a typo from reaching the
        // database as an out-of-range value (which surfaced as a 500).
        $autoFine = $this->rules->autoLateFine();

        $data = $request->validate([
            'fee_group_id' => ['required', 'integer', 'exists:fee_groups,id'],
            'fee_type_id' => ['required', 'integer', 'exists:fee_types,id'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
            // A fee of zero charges nobody anything and only clutters every ledger.
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'due_date' => ['nullable', 'date', 'after:2000-01-01', 'before:2100-01-01'],
        ] + ($autoFine ? [
            'fine_type' => ['required', 'in:none,percentage,fixed'],
            'fine_value' => ['nullable', 'numeric', 'min:0', 'max:9999999.99',
                // A percentage over 100 would fine a student more than the fee itself.
                Rule::when($request->input('fine_type') === 'percentage', ['max:100'])],
        ] : []));

        // Switch off: the late-fine settings are not part of this form, so whatever is saved stays untouched
        // (a new fee takes the column defaults: none / 0).
        if ($autoFine) {
            $data['fine_value'] = $data['fine_type'] === 'none' ? 0 : ($data['fine_value'] ?? 0);
        }

        // QA F-3: the same group + type + class twice would bill every student twice
        // for one fee. Trashed definitions count too (restoring one would recreate the clash).
        $probe = new FeeMaster(['fee_group_id' => $data['fee_group_id'], 'fee_type_id' => $data['fee_type_id'], 'class_id' => $data['class_id'] ?? null]);
        if ($master) {
            $probe->setAttribute($probe->getKeyName(), $master->getKey());
            $probe->exists = true;
        }

        if ($probe->duplicates()->exists()) {
            throw ValidationException::withMessages(['fee_type_id' => __('a4.master_duplicate')]);
        }

        return $data;
    }
}
