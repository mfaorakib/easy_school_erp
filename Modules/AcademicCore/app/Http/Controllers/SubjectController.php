<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Foundation\Support\GuardsRestore;
use Modules\Foundation\Support\ReferenceGuard;

class SubjectController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:academic.view', only: ['index', 'show']),
            new Middleware('permission:academic.create', only: ['create', 'store']),
            new Middleware('permission:academic.edit', only: ['edit', 'update']),
            new Middleware('permission:academic.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Subject::class;
    }

    public function index(Request $request)
    {
        $subjects = $this->scopeTrash(Subject::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'code']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('academiccore::subjects.index', compact('subjects'));
    }

    public function show(Subject $subject)
    {
        return view('academiccore::subjects.show', [
            'subject' => $subject,
            'classes' => SubjectAssignment::query()->where('subject_id', $subject->id)->distinct()->count('class_id'),
        ]);
    }

    public function create()
    {
        return view('academiccore::subjects.form', ['subject' => new Subject]);
    }

    public function store(Request $request)
    {
        Subject::create($this->validated($request));

        return redirect()->route('academic.subjects.index')->with('status', 'Subject created.');
    }

    public function edit(Subject $subject)
    {
        return view('academiccore::subjects.form', compact('subject'));
    }

    public function update(Request $request, Subject $subject)
    {
        $subject->update($this->validated($request, $subject));

        return redirect()->route('academic.subjects.index')->with('status', 'Subject updated.');
    }

    public function destroy(Subject $subject)
    {
        if ($this->inUse($subject)) {
            return back()->with('error', __('a1.subject_in_use', ['name' => $subject->name]));
        }

        $subject->delete();

        return redirect()->route('academic.subjects.index')->with('status', __('kit.trashed', ['name' => $subject->name]));
    }

    protected function bulkDelete(Model $model): void
    {
        if ($this->inUse($model)) {
            $this->refuse('subject in use');
        }

        $model->delete();
    }

    protected function beforeForceDelete(Model $model): void
    {
        if ($this->inUse($model) || ReferenceGuard::isReferenced('subject_id', $model->id)) {
            $this->refuse('subject in use');
        }
    }

    protected function restoreConflict(Model $model): ?string
    {
        return filled($model->code) && Subject::query()->where('code', $model->code)->whereKeyNot($model->id)->exists()
            ? __('a1.restore_code_taken', ['code' => $model->code])
            : null;
    }

    /** A subject that is taught to a class cannot be deleted: its marks and report cards would lose it. */
    private function inUse(Model $subject): bool
    {
        return SubjectAssignment::allYears()->where('subject_id', $subject->id)->exists();
    }

    /** `$subject` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?Subject $subject = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50',
                new UniqueScoped(Subject::class, 'code', $subject?->id, __('a1.subject_code_taken'))],
            'type' => ['required', 'in:theory,practical'],
            'has_practical' => ['nullable', 'boolean'],
            'pass_mark' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
