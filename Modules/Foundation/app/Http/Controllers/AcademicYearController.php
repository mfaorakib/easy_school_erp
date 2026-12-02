<?php

namespace Modules\Foundation\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Services\AcademicYearService;
use Modules\Foundation\Support\GuardsRestore;

/**
 * Academic Year setup screen. Creating a year here never touches the
 * currently-active one — AcademicYearService::create() is called with
 * activate=false so a school can prepare next year's row (and use it
 * as the promotion "To Year") well before it's actually time to switch
 * over. Activation is a separate, explicit action.
 *
 * Delete is soft (Trash tab, restore) but a session that is active, or that
 * already holds students, fees, marks or other activity, can never be removed —
 * the database cascades from academic_years into all of it.
 */
class AcademicYearController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    /** Tables whose rows mean "this session has really been used" (counted regardless of soft delete). */
    private const ACTIVITY_TABLES = [
        'student_records', 'student_promotions', 'student_attendances', 'fee_assignments', 'fee_carry_forwards',
        'student_fines', 'marks', 'exam_results', 'account_transactions', 'payslips', 'lessons', 'homeworks',
        'online_exams', 'admission_applications', 'leave_applications', 'student_leave_applications',
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.view', only: ['index', 'show']),
            new Middleware('permission:settings.manage', only: [
                'create', 'store', 'edit', 'update', 'destroy', 'restore', 'forceDestroy', 'bulk', 'activate', 'copyStructure',
            ]),
        ];
    }

    public function __construct(private readonly AcademicYearService $service) {}

    protected function trashModel(): string
    {
        return AcademicYear::class;
    }

    public function index(Request $request)
    {
        $years = $this->scopeTrash(AcademicYear::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'year']))
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        // Which sessions have been set up (have classes), so the list can flag the ones that have not.
        $withStructure = $years->getCollection()->filter(fn ($y) => $this->service->hasStructure($y->id))->pluck('id')->all();

        return view('foundation::academic_years.index', compact('years', 'withStructure'));
    }

    public function show(AcademicYear $academicYear)
    {
        $sources = AcademicYear::query()
            ->whereKeyNot($academicYear->id)
            ->orderByDesc('year')
            ->get()
            ->filter(fn ($y) => $this->service->hasStructure($y->id))
            ->mapWithKeys(fn ($y) => [$y->id => $y->title]);

        return view('foundation::academic_years.show', [
            'academicYear' => $academicYear->load('template'),
            'hasStructure' => $this->service->hasStructure($academicYear->id),
            'sources' => $sources,
            'inUse' => $this->isInUse($academicYear),
        ]);
    }

    public function create()
    {
        $suggestedYear = (int) (AcademicYear::max('year') ?? now()->year) + 1;
        $year = new AcademicYear([
            'title' => (string) $suggestedYear,
            'year' => $suggestedYear,
            'start_date' => $suggestedYear.'-01-01',
            'end_date' => $suggestedYear.'-12-31',
        ]);

        return view('foundation::academic_years.form', [
            'academicYear' => $year,
            'years' => AcademicYear::orderByDesc('year')->get(),
            'copyFromId' => optional(AcademicYear::current())->id,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $copyFromId = $data['copy_from_id'] ?? null;
        unset($data['copy_from_id']);

        $year = $this->service->create($data, activate: false, cloneFromId: $copyFromId ? (int) $copyFromId : null);

        $note = $copyFromId
            ? ' Its classes, sections, subjects, grade scale, exam types and rooms were copied from the chosen session.'
            : ' It has no classes yet - copy the structure from another session before using it.';

        return redirect()->route('foundation.academic-years.index')
            ->with('status', "Academic year {$year->title} created.{$note} It stays inactive until you activate it.");
    }

    public function edit(AcademicYear $academicYear)
    {
        return view('foundation::academic_years.form', [
            'academicYear' => $academicYear,
            'years' => collect(),
            'copyFromId' => null,
        ]);
    }

    public function update(Request $request, AcademicYear $academicYear)
    {
        $academicYear->update(collect($this->validated($request, $academicYear))->only(['title', 'year', 'start_date', 'end_date'])->all());

        return redirect()->route('foundation.academic-years.index')
            ->with('status', __('a1.year_updated', ['name' => $academicYear->title]));
    }

    public function destroy(AcademicYear $academicYear)
    {
        if ($why = $this->deleteBlocker($academicYear)) {
            return back()->with('error', $why);
        }

        $academicYear->delete();

        return redirect()->route('foundation.academic-years.index')
            ->with('status', __('kit.trashed', ['name' => $academicYear->title]));
    }

    protected function bulkDelete(Model $model): void
    {
        if ($why = $this->deleteBlocker($model)) {
            $this->refuse($why);
        }

        $model->delete();
    }

    protected function beforeForceDelete(Model $model): void
    {
        // The database cascades from academic_years into every year-scoped table.
        if ($model->is_active || $this->isInUse($model)) {
            $this->refuse('academic year in use');
        }
    }

    protected function restoreConflict(Model $model): ?string
    {
        $clash = AcademicYear::query()->whereKeyNot($model->id)
            ->where(fn ($q) => $q->where('title', $model->title)->orWhere('year', $model->year))
            ->exists();

        return $clash || $this->overlapsAnother($model->start_date, $model->end_date, $model->id)
            ? __('a1.year_restore_clash', ['name' => $model->title])
            : null;
    }

    /**
     * Switches the whole school over to this year — every year-scoped screen
     * (classes, attendance, exams, fees, …) starts reading/writing here
     * immediately for every user, so this is a deliberate, separate step
     * from creating the row.
     */
    public function activate(AcademicYear $academicYear)
    {
        $this->service->activate($academicYear->id);

        $message = "{$academicYear->title} is now the active academic year.";

        // Switching to a session nobody set up leaves every class, subject and exam
        // screen empty - say so now rather than leave the school to find out.
        if (! $this->service->hasStructure($academicYear->id)) {
            $message .= ' It has no classes yet: copy the structure from an earlier session on this page, or add them by hand.';
        }

        return redirect()->route('foundation.academic-years.index')->with('status', $message);
    }

    /**
     * Copies classes, sections, subjects, grade scale, exam types and rooms from an
     * earlier session into this one - for a session created before copying existed,
     * or one that was created empty. Anything already there is kept, not duplicated.
     */
    public function copyStructure(Request $request, AcademicYear $academicYear)
    {
        $data = $request->validate([
            'from_year_id' => ['required', 'integer', 'exists:academic_years,id', Rule::notIn([$academicYear->id])],
        ]);

        $this->service->copyStructure((int) $data['from_year_id'], $academicYear->id);

        return redirect()->route('foundation.academic-years.show', $academicYear)
            ->with('status', "The structure was copied into {$academicYear->title}.");
    }

    /** `$year` is the row being edited (null on create). */
    private function validated(Request $request, ?AcademicYear $year = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:50', Rule::unique('academic_years', 'title')->ignore($year?->id)],
            'year' => ['required', 'integer', 'min:2000', 'max:'.((int) date('Y') + 5), Rule::unique('academic_years', 'year')->ignore($year?->id)],
            'start_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'end_date' => ['required', 'date', 'after:start_date', 'before_or_equal:2100-12-31'],
            'copy_from_id' => ['nullable', 'integer', 'exists:academic_years,id'],
        ], [
            'title.unique' => __('a1.year_title_taken'),
            'year.unique' => __('a1.year_number_taken'),
            'year.max' => __('a1.year_too_far'),
        ]);

        if ($this->overlapsAnother($data['start_date'], $data['end_date'], $year?->id)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['start_date' => __('a1.year_overlap')]);
        }

        return $data;
    }

    /** True when [start, end] intersects the dates of another (live) session. */
    private function overlapsAnother($start, $end, ?int $ignoreId): bool
    {
        return AcademicYear::query()
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->exists();
    }

    private function deleteBlocker(Model $year): ?string
    {
        if ($year->is_active) {
            return __('a1.year_delete_active');
        }

        return $this->isInUse($year) ? __('a1.year_delete_in_use', ['name' => $year->title]) : null;
    }

    /** Does this session hold real activity (students enrolled, fees, marks ...)? Structure alone does not count. */
    private function isInUse(Model $year): bool
    {
        foreach (self::ACTIVITY_TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'academic_year_id')
                && DB::table($table)->where('academic_year_id', $year->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
