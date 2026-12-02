<?php

namespace Modules\Leave\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\HumanResource\Models\Staff;
use Modules\Leave\Models\TeacherEvaluation;
use Modules\Leave\Services\LeaveService;

class EvaluationController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        // One permission governs evaluations (viewing included) — as before.
        return [new Middleware('permission:leave.evaluation.manage')];
    }

    protected function trashModel(): string
    {
        return TeacherEvaluation::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->activityLabel();
    }

    public function index(Request $request)
    {
        $evaluations = $this->scopeTrash(TeacherEvaluation::query()->with('staff'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['staff.full_name', 'term']))
            ->latest('evaluation_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('leave::evaluations.index', compact('evaluations'));
    }

    public function show(TeacherEvaluation $evaluation)
    {
        $evaluation->load(['staff', 'evaluator']);

        return view('leave::evaluations.show', compact('evaluation'));
    }

    public function create()
    {
        return view('leave::evaluations.form', $this->formData(new TeacherEvaluation));
    }

    public function store(Request $request, LeaveService $leave)
    {
        $data = $this->validated($request);

        $leave->evaluate($data);

        return redirect()->route('leave.evaluations.index')->with('status', __('a2.evaluation_saved'));
    }

    public function edit(TeacherEvaluation $evaluation)
    {
        return view('leave::evaluations.form', $this->formData($evaluation));
    }

    public function update(Request $request, TeacherEvaluation $evaluation, LeaveService $leave)
    {
        $data = $this->validated($request, $evaluation);

        [$criteria, $total] = $leave->scoreCriteria($data['criteria']);

        $evaluation->update([
            'staff_id' => $data['staff_id'],
            'term' => $data['term'] ?? null,
            'evaluation_date' => $data['evaluation_date'],
            'criteria' => $criteria,
            'total_score' => $total,
            'remarks' => $data['remarks'] ?? null,
        ]);

        return redirect()->route('leave.evaluations.index')->with('status', __('a2.evaluation_saved'));
    }

    public function destroy(TeacherEvaluation $evaluation)
    {
        $evaluation->delete();

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($evaluation)]));
    }

    private function formData(TeacherEvaluation $evaluation): array
    {
        // Edit keeps the person already evaluated in the list even if they are no longer an active teacher.
        $teachers = Staff::teachers()->get()
            ->when($evaluation->exists && $evaluation->staff, fn ($c) => $c->push($evaluation->staff)->unique('id'))
            ->sortBy('full_name')
            ->mapWithKeys(fn ($t) => [$t->id => $t->displayName()]);

        return ['evaluation' => $evaluation, 'teachers' => $teachers];
    }

    private function validated(Request $request, ?TeacherEvaluation $evaluation = null): array
    {
        $data = $request->validate([
            'staff_id' => ['required', 'integer', 'exists:staff,id'],
            'term' => ['nullable', 'string', 'max:100'],
            // An evaluation records something that already happened.
            'evaluation_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'criteria' => ['required', 'array'],
            'criteria.*.name' => ['nullable', 'string', 'max:120'],
            'criteria.*.score' => ['nullable', 'numeric', 'min:0', 'max:10', 'required_with:criteria.*.name'],
        ], [
            'criteria.required' => __('a2.evaluation_needs_criteria'),
        ]);

        if (collect($data['criteria'])->filter(fn ($c) => filled($c['name'] ?? null))->isEmpty()) {
            throw ValidationException::withMessages(['criteria' => __('a2.evaluation_needs_criteria')]);
        }

        // One evaluation per teacher, term and day (the trash counts: restoring it would duplicate).
        $term = trim((string) ($data['term'] ?? ''));
        $duplicate = TeacherEvaluation::withTrashed()
            ->where('staff_id', $data['staff_id'])
            ->whereDate('evaluation_date', $data['evaluation_date'])
            ->where(fn ($q) => $term === ''
                ? $q->whereNull('term')->orWhere('term', '')
                : $q->where('term', $term))
            ->when($evaluation, fn ($q) => $q->whereKeyNot($evaluation->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['evaluation_date' => __('a2.evaluation_duplicate')]);
        }

        return $data;
    }
}
