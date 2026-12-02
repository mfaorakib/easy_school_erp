<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Models\StipendAward;
use Modules\Fees\Models\StipendProgram;
use Modules\Fees\Services\StipendService;
use Modules\Fees\Support\GuardedTrash;
use Modules\Fees\Support\PaymentChannel;
use Modules\Settings\Models\PaymentMethod;

/**
 * Who is on a stipend, and recording the money actually paid to them.
 */
class StipendAwardController extends Controller implements HasMiddleware
{
    use GuardedTrash, ManagesTrash {
        GuardedTrash::restore insteadof ManagesTrash;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:stipends.view', only: ['index', 'show']),
            new Middleware('permission:stipends.manage', only: ['store', 'awardClass', 'edit', 'update', 'destroy', 'restore', 'forceDestroy', 'bulk']),
            new Middleware('permission:stipends.disburse', only: ['disburse']),
        ];
    }

    public function __construct(private readonly StipendService $service) {}

    protected function trashModel(): string
    {
        return StipendAward::class;
    }

    protected function trashName(Model $model): string
    {
        $model->loadMissing(['student', 'program']);

        return trim(($model->student?->full_name ?? '').' — '.($model->program?->name ?? ''), ' —') ?: '#'.$model->getKey();
    }

    public function index(Request $request)
    {
        $programId = $request->integer('program_id') ?: null;
        $classId = $request->integer('class_id') ?: null;

        $awards = $this->scopeTrash(StipendAward::query(), $request)
            ->with(['program', 'student'])
            ->withSum('disbursements as paid_sum', 'amount')
            ->withCount('disbursements as paid_count')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no', 'payee_name']))
            ->when($programId, fn ($q) => $q->where('stipend_program_id', $programId))
            ->when(in_array($request->query('status'), ['active', 'suspended', 'ended'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->when($classId, fn ($q) => $q->whereHas(
                'student.liveRecord',
                fn ($r) => $r->where('class_id', $classId)
            ))
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $programs = StipendProgram::active()->orderBy('name')->get();

        return view('fees::stipends.awards.index', [
            'awards' => $awards,
            'programs' => $programs,
            'programOptions' => $programs->pluck('name', 'id'),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'methods' => $this->methods(),
        ]);
    }

    /** Award a programme to one student. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'stipend_program_id' => ['required', 'integer', 'exists:stipend_programs,id'],
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'awarded_on' => ['nullable', 'date', 'before_or_equal:today', 'after:2000-01-01'],
            'payee_name' => ['nullable', 'string', 'max:150'],
            'payee_account' => ['nullable', 'string', 'max:60'],
            'payee_method' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $program = StipendProgram::findOrFail($data['stipend_program_id']);
        $this->service->award($program, (int) $data['student_id'], $data);

        return back()->with('status', __('a4.award_created'));
    }

    /** Award a programme to a whole class/section at once (a government list). */
    public function awardClass(Request $request)
    {
        $data = $request->validate([
            'stipend_program_id' => ['required', 'integer', 'exists:stipend_programs,id'],
            'class_id' => ['nullable', 'integer', 'exists:classes,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ]);

        $program = StipendProgram::findOrFail($data['stipend_program_id']);
        $count = $this->service->awardToClass($program, $data['class_id'] ?? null, $data['section_id'] ?? null);

        return back()->with('status', __('a4.award_class_n', ['n' => $count]));
    }

    public function show(StipendAward $award)
    {
        $award->load(['program', 'student', 'awarder']);

        // Every payment made under the award, voided ones included (dimmed, with Restore): a ledger is read as a whole.
        $disbursements = $award->disbursements()->withTrashed()->with('payer')
            ->orderByDesc('paid_on')->orderByDesc('id')
            ->paginate(15, pageName: 'payments_page');

        return view('fees::stipends.awards.show', [
            'award' => $award,
            'disbursements' => $disbursements,
            'methods' => $this->methods(),
        ]);
    }

    public function edit(StipendAward $award)
    {
        $award->load(['program', 'student']);

        return view('fees::stipends.awards.form', ['award' => $award, 'methods' => $this->methods()]);
    }

    public function update(Request $request, StipendAward $award)
    {
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'payee_name' => ['nullable', 'string', 'max:150'],
            'payee_account' => ['nullable', 'string', 'max:60'],
            'payee_method' => ['nullable', 'string', 'max:30'],
            'status' => ['required', 'in:active,suspended,ended'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $award->update($data);

        return redirect()->route('fees.stipends.awards.show', $award)->with('status', __('a4.award_updated'));
    }

    /** Record one instalment paid to this student. */
    public function disburse(Request $request, StipendAward $award)
    {
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:9999999.99'],
            // Money already handed over, so it cannot be dated in the future.
            'paid_on' => ['required', 'date', 'before_or_equal:today', 'after:2000-01-01'],
            'period' => ['nullable', 'string', 'max:40'],
            'method' => ['required', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        // Same rule as collecting a fee: cash has no transaction reference, anything else must record one.
        if (PaymentChannel::isCash($data['method'])) {
            $data['reference'] = null;
        } elseif (blank($data['reference'] ?? null)) {
            throw ValidationException::withMessages(['reference' => __('a4.reference_required', ['method' => $data['method']])]);
        }

        $before = $award->disbursements()->count();
        $this->service->disburse($award, $data);
        $recorded = $award->disbursements()->count() > $before;

        return back()->with('status', $recorded ? __('a4.disbursement_recorded') : __('a4.disbursement_already_recorded'));
    }

    public function destroy(StipendAward $award)
    {
        // Paid money must stay auditable; end the award, or void its payments first, rather than erase it.
        if ($this->hasPayments($award)) {
            return back()->with('error', __('a4.award_has_payments'));
        }

        $award->delete();

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($award)]));
    }

    protected function bulkDelete(Model $model): void
    {
        if ($this->hasPayments($model)) {
            throw PaymentChannel::inUse('award has payments');
        }

        $model->delete();
    }

    /** Disbursements cascade-delete with their award, so an award that ever had a payment (even a voided one) is never force-deleted. */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->disbursements()->withTrashed()->exists()) {
            throw PaymentChannel::inUse('award has payment history');
        }
    }

    private function hasPayments(Model $award): bool
    {
        return $award->disbursements()->exists();
    }

    /** @return \Illuminate\Support\Collection<string,string> */
    private function methods()
    {
        $methods = PaymentMethod::active()->pluck('name', 'name');

        return $methods->isEmpty() ? collect(['Cash' => 'Cash']) : $methods;
    }

    /** Student picker for the "award one student" form. */
    public function students(Request $request)
    {
        $q = trim((string) $request->get('q'));

        return Student::where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(
                fn ($w2) => $w2->where('full_name', 'like', "%$q%")->orWhere('admission_no', $q)
            ))
            ->limit(20)
            ->get(['id', 'full_name', 'admission_no']);
    }
}
