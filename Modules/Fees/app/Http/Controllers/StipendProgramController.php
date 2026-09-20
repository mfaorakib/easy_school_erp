<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Fees\Models\StipendProgram;

/**
 * Stipend/scholarship programmes — the schemes a school disburses under.
 * Awarding students and recording payments live in StipendAwardController.
 */
class StipendProgramController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:stipends.view', only: ['index']),
            new Middleware('permission:stipends.manage', only: ['create', 'store', 'edit', 'update', 'destroy']),
        ];
    }

    public function index()
    {
        return view('fees::stipends.programs.index', [
            'programs' => StipendProgram::withCount('awards')->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('fees::stipends.programs.form', ['program' => new StipendProgram]);
    }

    public function store(Request $request)
    {
        StipendProgram::create($this->validated($request));

        return redirect()->route('fees.stipends.programs.index')->with('status', 'Stipend programme created.');
    }

    public function edit(StipendProgram $program)
    {
        return view('fees::stipends.programs.form', compact('program'));
    }

    public function update(Request $request, StipendProgram $program)
    {
        $program->update($this->validated($request, $program));

        return redirect()->route('fees.stipends.programs.index')->with('status', 'Stipend programme updated.');
    }

    public function destroy(StipendProgram $program)
    {
        // A programme students have already been paid under is part of the
        // school's financial history — deactivate it instead of deleting, so
        // past disbursement reports keep naming their source.
        if ($program->awards()->exists()) {
            return redirect()->route('fees.stipends.programs.index')
                ->withErrors(['program' => 'This programme has awards and cannot be deleted. Mark it inactive instead.']);
        }

        $program->delete();

        return redirect()->route('fees.stipends.programs.index')->with('status', 'Stipend programme deleted.');
    }

    /** `$program` is the row being edited, so its own code doesn't clash with itself. */
    private function validated(Request $request, ?StipendProgram $program = null): array
    {
        $data = $request->validate([
            'name'           => ['required', 'string', 'max:150'],
            'code'           => ['nullable', 'string', 'max:40', Rule::unique('stipend_programs', 'code')->ignore($program?->id)],
            'source'         => ['required', Rule::in(StipendProgram::SOURCES)],
            'funder'         => ['nullable', 'string', 'max:150'],
            'default_amount' => ['required', 'numeric', 'min:0'],
            'description'    => ['nullable', 'string', 'max:1000'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
