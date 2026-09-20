<?php

namespace Modules\Examination\Http\Controllers;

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
        ExamType::create($request->validate(['name' => ['required', 'string', 'max:100']]));

        return redirect()->route('exam.types.index')->with('status', 'Exam type created.');
    }

    public function edit(ExamType $type)
    {
        return view('examination::types.form', compact('type'));
    }

    public function update(Request $request, ExamType $type)
    {
        $type->update($request->validate(['name' => ['required', 'string', 'max:100']]));

        return redirect()->route('exam.types.index')->with('status', 'Exam type updated.');
    }

    public function destroy(ExamType $type)
    {
        $type->delete();

        return redirect()->route('exam.types.index')->with('status', 'Exam type deleted.');
    }
}
