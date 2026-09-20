<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Examination\Models\GradeScale;

class GradeScaleController extends Controller implements HasMiddleware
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
        return view('examination::grades.index', ['grades' => GradeScale::orderByDesc('mark_from')->get()]);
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

        return redirect()->route('exam.grades.index')->with('status', 'Grade deleted.');
    }

    /**
     * `$grade` is the row being edited (null on create) so it is excluded from
     * the overlap check against itself.
     */
    private function validated(Request $request, ?GradeScale $grade = null): array
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:20', Rule::unique('grade_scales', 'name')->ignore($grade?->id)],
            'gpa'       => ['required', 'numeric', 'min:0'],
            'mark_from' => ['required', 'numeric', 'min:0', 'max:100'],
            // gte:mark_from — a reversed range like 90..10 matches no mark at
            // all, so every result silently fell through to "no grade".
            'mark_upto' => ['required', 'numeric', 'min:0', 'max:100', 'gte:mark_from'],
        ]);

        // Two grades covering the same mark make grading ambiguous — whichever
        // row happens to be found first wins. Reject the overlap outright.
        $overlap = GradeScale::when($grade, fn ($q) => $q->whereKeyNot($grade->id))
            ->where('mark_from', '<=', $data['mark_upto'])
            ->where('mark_upto', '>=', $data['mark_from'])
            ->first();

        if ($overlap) {
            throw ValidationException::withMessages([
                'mark_from' => "This range overlaps the existing grade {$overlap->name} ({$overlap->mark_from}–{$overlap->mark_upto}).",
            ]);
        }

        return $data;
    }
}
