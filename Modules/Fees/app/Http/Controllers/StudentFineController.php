<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\Fees\Models\FeeReceiptTemplate;
use Modules\Fees\Models\StudentFine;
use Modules\Fees\Services\StudentFineService;
use Modules\Fees\Support\GuardedTrash;
use Modules\Fees\Support\ResolvesVoidReason;

/**
 * Ad-hoc, one-off student fines (disciplinary/other reasons) — separate from
 * the structured Fee Group/Type/Master/Assignment collection flow.
 *
 * pending → Edit / Collect / Waive / Delete.  collected → Receipt / Delete (a void: the income
 * leaves the books, Restore re-applies it).  waived → kept for the record.
 *
 * Who may do what:
 *   fees.view          read the list, a fine, a receipt
 *   fees.fines.manage  impose, adjust (edit amount / reason / reference), waive, trash and restore a fine —
 *                      a right a school can give a teacher WITHOUT letting them take money
 *   fees.collect       take the fine's payment (posts income). Because deleting or restoring a COLLECTED
 *                      fine moves that income out of / back into the books, those also need fees.collect.
 */
class StudentFineController extends Controller implements HasMiddleware
{
    use GuardedTrash, ManagesTrash {
        GuardedTrash::restore insteadof ManagesTrash;
        GuardedTrash::restore as private restoreFine;
        ManagesTrash::forceDestroy as private forceDestroyFine;
        ManagesTrash::bulk as private bulkFines;
    }
    use ResolvesVoidReason;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view', only: ['index', 'show', 'receipt']),
            new Middleware('permission:fees.fines.manage', only: ['store', 'edit', 'update', 'waive', 'destroy', 'restore', 'forceDestroy', 'bulk']),
            new Middleware('permission:fees.collect', only: ['collect']),
        ];
    }

    public function __construct(private readonly StudentFineService $service) {}

    protected function trashModel(): string
    {
        return StudentFine::class;
    }

    protected function trashName(Model $model): string
    {
        return (string) ($model->receipt_no ?: '#'.$model->getKey());
    }

    public function index(Request $request)
    {
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        $status = $request->input('status') ?: null;

        $fines = $this->scopeTrash(StudentFine::query(), $request)
            ->with([
                'student.records' => fn ($q) => $q->live()->with(['schoolClass', 'section']),
                'imposedBy',
            ])
            ->tap(fn ($q) => TableQuery::search($q, $request, ['reason', 'receipt_no', 'student.full_name', 'student.admission_no']))
            ->when($classId, fn ($q) => $q->whereHas('student.records', fn ($r) => $r->live()
                ->where('class_id', $classId)
                ->when($sectionId, fn ($r2) => $r2->where('section_id', $sectionId))))
            ->when($status === 'collected', fn ($q) => $q->where('is_collected', true))
            ->when($status === 'pending', fn ($q) => $q->where('is_collected', false)->whereNull('waived_at'))
            ->when($status === 'waived', fn ($q) => $q->whereNotNull('waived_at'))
            ->orderByDesc('fine_date')->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::fines.index', [
            'fines' => $fines,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(StudentFine $fine)
    {
        return view('fees::fines.show', [
            'fine' => $fine->load(['student.records' => fn ($q) => $q->live()->with(['schoolClass', 'section']), 'imposedBy']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        $this->service->impose(
            Student::findOrFail($data['student_id']),
            $data['reason'],
            (float) $data['amount'],
            $data['fine_date'] ?? null,
            $data['reference_name'] ?? null,
        );

        return redirect()->route('fees.fines.index', $request->only(['class_id', 'section_id', 'status']))
            ->with('status', __('a4.fine_recorded'));
    }

    public function edit(StudentFine $fine)
    {
        if ($fine->status() !== 'pending') {
            return redirect()->route('fees.fines.show', $fine)->with('error', __('a4.fine_locked'));
        }

        return view('fees::fines.form', ['fine' => $fine->load(['student.records' => fn ($q) => $q->live()->with(['schoolClass', 'section'])])]);
    }

    public function update(Request $request, StudentFine $fine)
    {
        // A collected fine has posted income at this amount, a waived one is closed: only a pending fine can change.
        if ($fine->status() !== 'pending') {
            return redirect()->route('fees.fines.show', $fine)->with('error', __('a4.fine_locked'));
        }

        $data = $request->validate(Arr::except($this->rules(), 'student_id'));
        $data['reference_name'] = $this->service->cleanReference($data['reference_name'] ?? null);
        $fine->update($data);   // logged by LogsActivity: who, and the new amount / reason / reference

        return redirect()->route('fees.fines.index')->with('status', __('a4.fine_updated'));
    }

    public function collect(StudentFine $fine)
    {
        try {
            $this->service->collect($fine);
        } catch (\RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', __('a4.fine_collected'));
    }

    public function waive(Request $request, StudentFine $fine)
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'reference_name' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $this->service->waive($fine, $data['reason'], $data['reference_name'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('fees.fines.index')->with('status', __('a4.fine_waived'));
    }

    public function destroy(Request $request, StudentFine $fine)
    {
        $this->authorizeMoneyMove($request, $fine);
        $this->service->void($fine, $this->voidReason($request));

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($fine)]));
    }

    protected function bulkDelete(Model $model): void
    {
        $this->mustBeAllowedToMoveMoney(request(), $model);
        $this->service->void($model, __('a4.voided_by', ['name' => request()->user()?->name ?? '—', 'date' => now()->format('d M Y')]));
    }

    public function restore(Request $request, $id): RedirectResponse
    {
        $this->authorizeMoneyMove($request, $this->trashQuery()->findOrFail($id));

        return $this->restoreFine($request, $id);
    }

    public function forceDestroy(Request $request, $id): RedirectResponse
    {
        $this->authorizeMoneyMove($request, $this->trashQuery()->findOrFail($id));

        return $this->forceDestroyFine($request, $id);
    }

    /**
     * Bulk delete / restore / force. Someone who may manage fines but not collect money simply does not get
     * the collected ones moved (they are left alone and counted), so a tick-all can never touch the books.
     */
    public function bulk(Request $request): RedirectResponse
    {
        if (! $request->user()?->can('fees.collect')) {
            $ids = array_map('strval', array_values((array) $request->input('ids', [])));
            $collected = $this->trashQuery()->whereKey($ids)->where('is_collected', true)->pluck('id')->map(fn ($i) => (string) $i)->all();

            if ($collected !== []) {
                $rest = array_values(array_diff($ids, $collected));
                if ($rest === []) {
                    return back()->with('error', __('p12.fine_collected_needs_collect'));
                }
                $request->merge(['ids' => $rest]);

                return $this->bulkFines($request)->with('error', __('p12.fine_collected_skipped', ['n' => count($collected)]));
            }
        }

        return $this->bulkFines($request);
    }

    /** Deleting, restoring or permanently deleting a COLLECTED fine moves its income in or out of the books: only someone who may collect money does that. */
    private function authorizeMoneyMove(Request $request, Model $fine): void
    {
        abort_unless($this->mayMoveMoney($request, $fine), 403, __('p12.fine_collected_needs_collect'));
    }

    private function mustBeAllowedToMoveMoney(Request $request, Model $fine): void
    {
        if (! $this->mayMoveMoney($request, $fine)) {
            throw ValidationException::withMessages(['fine' => __('p12.fine_collected_needs_collect')]);
        }
    }

    private function mayMoveMoney(Request $request, Model $fine): bool
    {
        return ! $fine->is_collected || (bool) $request->user()?->can('fees.collect');
    }

    public function receipt(StudentFine $fine)
    {
        abort_unless($fine->is_collected, 404);

        return view('fees::fines.receipt', [
            'fine' => $fine->load(['student.records.schoolClass', 'student.records.section', 'imposedBy']),
            'template' => FeeReceiptTemplate::current(),
        ]);
    }

    /** QA FN-1 / VAL-1: a fine is dated no later than today (and not years back) and its amount is capped. */
    private function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'reason' => ['required', 'string', 'max:191'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'fine_date' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:'.now()->subYears(3)->toDateString()],
            // Who recommended it: any person's name, free text, optional.
            'reference_name' => ['nullable', 'string', 'max:150'],
        ];
    }
}
