<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Section;

class SectionController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:academic.view', only: ['index']),
            new Middleware('permission:academic.create', only: ['create', 'store']),
            new Middleware('permission:academic.edit', only: ['edit', 'update']),
            new Middleware('permission:academic.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        $sections = Section::orderBy('name')->get();

        return view('academiccore::sections.index', compact('sections'));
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
        $section->delete();

        return redirect()->route('academic.sections.index')->with('status', 'Section deleted.');
    }

    /** `$section` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?Section $section = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100',
                new UniqueScoped(Section::class, 'name', $section?->id, 'A section with this name already exists.')],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
    }
}
