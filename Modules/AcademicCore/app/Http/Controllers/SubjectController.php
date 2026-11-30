<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Subject;

class SubjectController extends Controller implements HasMiddleware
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
        $subjects = Subject::orderBy('name')->get();

        return view('academiccore::subjects.index', compact('subjects'));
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
        $subject->delete();

        return redirect()->route('academic.subjects.index')->with('status', 'Subject deleted.');
    }

    /** `$subject` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?Subject $subject = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50',
                new UniqueScoped(Subject::class, 'code', $subject?->id, 'A subject with this code already exists.')],
            'type' => ['required', 'in:theory,practical'],
            'has_practical' => ['nullable', 'boolean'],
            'pass_mark' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
    }
}
