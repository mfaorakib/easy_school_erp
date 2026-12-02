<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Foundation\Support\GuardsRestore;
use Modules\Foundation\Support\ReferenceGuard;

class SectionController extends Controller implements HasMiddleware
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
        return Section::class;
    }

    public function index(Request $request)
    {
        $sections = $this->scopeTrash(Section::query()->withCount('classes'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('academiccore::sections.index', compact('sections'));
    }

    public function show(Section $section)
    {
        $section->load('classes');

        return view('academiccore::sections.show', [
            'section' => $section,
            'students' => StudentRecord::live()->where('section_id', $section->id)->count(),
        ]);
    }

    public function create()
    {
        return view('academiccore::sections.form', ['section' => new Section]);
    }

    public function store(Request $request)
    {
        Section::create($this->validated($request));

        return redirect()->route('academic.sections.index')->with('status', 'Section created.');
    }

    public function edit(Section $section)
    {
        return view('academiccore::sections.form', compact('section'));
    }

    public function update(Request $request, Section $section)
    {
        $section->update($this->validated($request, $section));

        return redirect()->route('academic.sections.index')->with('status', 'Section updated.');
    }

    public function destroy(Section $section)
    {
        if ($this->inUse($section)) {
            return back()->with('error', __('a1.section_in_use', ['name' => $section->name]));
        }

        $section->delete();

        return redirect()->route('academic.sections.index')->with('status', __('kit.trashed', ['name' => $section->name]));
    }

    protected function bulkDelete(Model $model): void
    {
        if ($this->inUse($model)) {
            $this->refuse('section in use');
        }

        $model->delete();
    }

    protected function beforeForceDelete(Model $model): void
    {
        if ($this->inUse($model) || ReferenceGuard::isReferenced('section_id', $model->id, ['class_sections'])) {
            $this->refuse('section in use');
        }
    }

    protected function restoreConflict(Model $model): ?string
    {
        return Section::query()->where('name', $model->name)->whereKeyNot($model->id)->exists()
            ? __('a1.restore_name_taken', ['name' => $model->name])
            : null;
    }

    /** A section with students enrolled, subjects or a class teacher cannot go: those records would lose it. */
    private function inUse(Model $section): bool
    {
        return StudentRecord::allYears()->where('section_id', $section->id)->exists()
            || SubjectAssignment::allYears()->where('section_id', $section->id)->exists()
            || ClassTeacherAssignment::allYears()->where('section_id', $section->id)->exists();
    }

    /** `$section` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?Section $section = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100',
                new UniqueScoped(Section::class, 'name', $section?->id, __('a1.section_name_taken'))],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
