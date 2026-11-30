<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Examination\Models\ExamType;

class ExamTypeController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['index']),
            new Middleware('permission:examination.create', only: ['create', 'store']),
            new Middleware('permission:examination.edit', only: ['edit', 'update']),
            new Middleware('permission:examination.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('examination::types.index', ['types' => ExamType::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('examination::types.form', ['type' => new ExamType]);
    }

    public function store(Request $request)
    {
        ExamType::create($this->validated($request));

        return redirect()->route('exam.types.index')->with('status', 'Exam type created.');
    }

    public function edit(ExamType $type)
    {
        return view('examination::types.form', compact('type'));
    }

    public function update(Request $request, ExamType $type)
    {
        $type->update($this->validated($request, $type));

        return redirect()->route('exam.types.index')->with('status', 'Exam type updated.');
    }

    public function destroy(ExamType $type)
    {
        $type->delete();

        return redirect()->route('exam.types.index')->with('status', 'Exam type deleted.');
    }

    /** `$type` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?ExamType $type = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100',
                new UniqueScoped(ExamType::class, 'name', $type?->id, 'An exam type with this name already exists.')],
        ]);
    }
}
