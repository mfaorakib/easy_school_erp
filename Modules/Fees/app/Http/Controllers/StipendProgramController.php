<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Fees\Models\StipendProgram;
use Modules\Fees\Support\PaymentChannel;

/**
 * Stipend/scholarship programmes — the schemes a school disburses under.
 * Awarding students and recording payments live in StipendAwardController.
 */
class StipendProgramController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:stipends.view', only: ['index', 'show']),
            new Middleware('permission:stipends.manage', only: ['create', 'store', 'edit', 'update', 'destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return StipendProgram::class;
    }

    public function index(Request $request)
    {
        $programs = $this->scopeTrash(StipendProgram::query()->withCount('awards'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'code', 'funder']))
            ->when(in_array($request->query('source'), StipendProgram::SOURCES, true), fn ($q) => $q->where('source', $request->query('source')))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::stipends.programs.index', compact('programs'));
    }

    public function show(StipendProgram $program)
    {
        $awards = $program->awards()->with('student')->latest('id')->paginate(10, pageName: 'awards_page');

        return view('fees::stipends.programs.show', compact('program', 'awards'));
    }

    public function create()
    {
        return view('fees::stipends.programs.form', ['program' => new StipendProgram(['source' => 'government', 'is_active' => true, 'default_amount' => 0])]);
    }

    public function store(Request $request)
    {
        StipendProgram::create($this->validated($request));

        return redirect()->route('fees.stipends.programs.index')->with('status', __('a4.program_created'));
    }

    public function edit(StipendProgram $program)
    {
        return view('fees::stipends.programs.form', compact('program'));
    }

    public function update(Request $request, StipendProgram $program)
    {
        $program->update($this->validated($request, $program));

        return redirect()->route('fees.stipends.programs.index')->with('status', __('a4.program_updated'));
    }

    public function destroy(StipendProgram $program)
    {
        // A programme students have already been paid under is part of the
        // school's financial history — deactivate it instead of deleting, so
        // past disbursement reports keep naming their source.
        if ($this->inUse($program)) {
            return back()->with('error', __('a4.program_has_awards'));
        }

        $program->delete();

        return back()->with('status', __('kit.trashed', ['name' => $program->name]));
    }

    protected function bulkDelete(Model $model): void
    {
        if ($this->inUse($model)) {
            throw PaymentChannel::inUse('programme has awards');
        }

        $model->delete();
    }

    /** awards (and their disbursements) cascade-delete with a programme, so one that ever had awards is never force-deleted. */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->awards()->allYears()->withTrashed()->exists()) {
            throw PaymentChannel::inUse('programme has awards');
        }
    }

    private function inUse(Model $program): bool
    {
        return $program->awards()->allYears()->exists();
    }

    /** `$program` is the row being edited, so its own code doesn't clash with itself. */
    private function validated(Request $request, ?StipendProgram $program = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:40', Rule::unique('stipend_programs', 'code')->ignore($program?->id)],
            'source' => ['required', Rule::in(StipendProgram::SOURCES)],
            'funder' => ['nullable', 'string', 'max:150'],
            'default_amount' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], ['code.unique' => __('a4.unique_check_trash')]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
