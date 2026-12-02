<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\Examination\Models\GradeScale;

class GradeScaleController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        restore as protected restoreFromTrash;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['index', 'show']),
            new Middleware('permission:examination.create', only: ['create', 'store']),
            new Middleware('permission:examination.edit', only: ['edit', 'update']),
            new Middleware('permission:examination.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return GradeScale::class;
    }

    public function index(Request $request)
    {
        $grades = $this->scopeTrash(GradeScale::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderByDesc('mark_from')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('examination::grades.index', compact('grades'));
    }

    public function show(GradeScale $grade)
    {
        return view('examination::grades.show', compact('grade'));
    }

    public function create()
    {
        return view('examination::grades.form', ['grade' => new GradeScale]);
    }

    public function store(Request $request)
    {
        GradeScale::create($this->validated($request));

        return redirect()->route('exam.grades.index')->with('status', 'Grade created.');
    }

    public function edit(GradeScale $grade)
    {
        return view('examination::grades.form', compact('grade'));
    }

    public function update(Request $request, GradeScale $grade)
    {
        $grade->update($this->validated($request, $grade));

        return redirect()->route('exam.grades.index')->with('status', 'Grade updated.');
    }

    public function destroy(GradeScale $grade)
    {
        $grade->delete();

        return redirect()->route('exam.grades.index')->with('status', __('kit.trashed', ['name' => $grade->name]));
    }

    /**
     * A removed grade whose mark range has since been taken by another grade must not
     * come back on top of it: two grades covering one mark make grading ambiguous.
     */
    public function restore(Request $request, $id): \Illuminate\Http\RedirectResponse
    {
        $grade = $this->trashQuery()->findOrFail($id);

        if ($grade->trashed() && ($overlap = $this->overlapping($grade->mark_from, $grade->mark_upto, $grade))) {
            return back()->with('error', __('a5.grade_restore_overlap', [
                'name' => $grade->name, 'other' => $overlap->name,
                'from' => (int) $overlap->mark_from, 'to' => (int) $overlap->mark_upto,
            ]));
        }

        return $this->restoreFromTrash($request, $id);
    }

    /**
     * `$grade` is the row being edited (null on create) so it is excluded from
     * the overlap check against itself.
     */
    private function validated(Request $request, ?GradeScale $grade = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:20', new UniqueScoped(GradeScale::class, 'name', $grade?->id, __('a5.grade_exists'))],
            'gpa' => ['required', 'numeric', 'min:0', 'max:10'],
            'mark_from' => ['required', 'numeric', 'min:0', 'max:100'],
            // gte:mark_from — a reversed range like 90..10 matches no mark at
            // all, so every result silently fell through to "no grade".
            'mark_upto' => ['required', 'numeric', 'min:0', 'max:100', 'gte:mark_from'],
        ]);

        // Two grades covering the same mark make grading ambiguous — whichever
        // row happens to be found first wins. Reject the overlap outright.
        $overlap = $this->overlapping($data['mark_from'], $data['mark_upto'], $grade);

        if ($overlap) {
            throw ValidationException::withMessages([
                'mark_from' => "This range overlaps the existing grade {$overlap->name} ({$overlap->mark_from}–{$overlap->mark_upto}).",
            ]);
        }

        return $data;
    }

    private function overlapping(mixed $from, mixed $upto, ?GradeScale $ignore): ?GradeScale
    {
        return GradeScale::when($ignore, fn ($q) => $q->whereKeyNot($ignore->id))
            ->where('mark_from', '<=', $upto)
            ->where('mark_upto', '>=', $from)
            ->first();
    }
}
