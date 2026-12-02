<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Support\Context;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentPromotion;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Services\PromotionService;
use Modules\Foundation\Models\AcademicYear;

class PromotionController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:students.promote'),
        ];
    }

    public function __construct(private readonly PromotionService $service) {}

    public function create(Request $request)
    {
        $fromClass = $request->integer('from_class') ?: null;
        $fromSection = $request->integer('from_section') ?: null;

        $classes = $this->orderedClasses();
        $sections = Section::active()->orderBy('name')->get();
        $years = AcademicYear::orderByDesc('start_date')->get();
        $current = AcademicYear::current();

        $students = collect();
        if ($fromClass && $fromSection) {
            // Live enrollments in the active year for this class/section.
            $records = StudentRecord::live()
                ->where('class_id', $fromClass)
                ->where('section_id', $fromSection)
                ->with('student')
                ->orderBy('roll_no')
                ->get();
            $students = $records->map(fn ($r) => $r->student)->filter()->values();
        }

        // Safe defaults: the session right AFTER the current one (never the furthest one), the next
        // class up, and the section of the same name. The page used to default to the furthest session.
        $nextYear = $current
            ? $years->where('start_date', '>', $current->start_date)->sortBy('start_date')->first()
            : null;
        $fromIndex = $fromClass ? $classes->search(fn ($c) => $c->id === $fromClass) : false;
        $nextClass = $fromIndex !== false ? $classes->get($fromIndex + 1) : null;
        $sameSection = $fromSection ? $sections->firstWhere('name', optional($sections->firstWhere('id', $fromSection))->name) : null;

        return view('academiccore::promotion.create', [
            'classes' => $classes,
            'sections' => $sections,
            'years' => $years,
            'current' => $current,
            'fromClass' => $fromClass,
            'fromSection' => $fromSection,
            'students' => $students,
            'defaultYear' => $nextYear?->id,
            'defaultClass' => $nextClass?->id,
            'defaultSection' => $sameSection?->id,
            // P (passed) | F (failed) | N (no result yet) per student, from the latest exam.
            'outcomes' => $this->service->outcomes($students->pluck('id')->all()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'to_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'to_class_id' => ['required', 'integer', 'exists:classes,id'],
            'to_section_id' => ['required', 'integer', 'exists:sections,id'],
            'student_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'include_failed' => ['nullable', 'boolean'],
        ]);

        $this->assertOnCurrentRoll($data['student_ids']);
        $this->assertLaterSession((int) $data['to_year_id']);

        $outcomes = $this->service->outcomes(array_map('intval', $data['student_ids']));
        $this->assertSensibleMove($data['student_ids'], (int) $data['to_class_id'], $outcomes, $request->boolean('include_failed'));

        // The classes on this screen belong to the session being closed; the student
        // is enrolled in the SAME class of the session being opened.
        [$toClassId, $toSectionId] = $this->placementInYear((int) $data['to_year_id'], (int) $data['to_class_id'], (int) $data['to_section_id']);

        $items = array_map(fn ($id) => [
            'student_id' => (int) $id,
            'class_id' => $toClassId,
            'section_id' => $toSectionId,
            'result' => $outcomes[(int) $id]['status'],
        ], $data['student_ids']);

        $result = $this->service->promote(
            Context::academicYearId(),
            (int) $data['to_year_id'],
            $items,
        );

        return redirect()->route('academic.promotion.history')->with(
            'status',
            "Promotion done — promoted: {$result['promoted']}, skipped: {$result['skipped']}."
        );
    }

    /**
     * Terminal-class finishers (e.g. Class 10 / SSC) leave the roll instead
     * of moving to a next class — no to_year/to_class/to_section is asked
     * for, since graduate() intentionally creates no new enrollment.
     */
    public function graduate(Request $request)
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        $this->assertOnCurrentRoll($data['student_ids']);

        $items = array_map(fn ($id) => [
            'student_id' => (int) $id,
            'class_id' => null,
            'section_id' => null,
        ], $data['student_ids']);

        $result = $this->service->promote(
            Context::academicYearId(),
            Context::academicYearId(),
            $items,
            graduateAll: true,
        );

        return redirect()->route('academic.promotion.history')->with(
            'status',
            "Graduation done — graduated: {$result['graduated']}, skipped: {$result['skipped']}."
        );
    }

    /** The audit trail of promotions and graduations, each reversible while nothing depends on it. */
    public function history(Request $request)
    {
        $promotions = StudentPromotion::query()
            ->with('student')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no', 'admission_no']))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $classes = SchoolClass::allYears()->whereIn('id', $promotions->pluck('previous_class_id')->merge($promotions->pluck('current_class_id'))->filter()->unique())->pluck('name', 'id');
        $sections = Section::allYears()->whereIn('id', $promotions->pluck('previous_section_id')->merge($promotions->pluck('current_section_id'))->filter()->unique())->pluck('name', 'id');
        $years = AcademicYear::whereIn('id', $promotions->pluck('previous_year_id')->merge($promotions->pluck('current_year_id'))->filter()->unique())->pluck('title', 'id');

        return view('academiccore::promotion.history', compact('promotions', 'classes', 'sections', 'years'));
    }

    public function undo(StudentPromotion $promotion)
    {
        $this->service->undo($promotion);

        return back()->with('status', __('a1.promotion_undone', ['name' => $promotion->student?->full_name ?? '#'.$promotion->student_id]));
    }

    /** The current session's classes in teaching order (position, then the number in the name, then name). */
    private function orderedClasses(): Collection
    {
        return SchoolClass::active()->get()
            ->sortBy(fn ($c) => sprintf('%06d-%06d-%s', (int) $c->position, preg_match('/\d+/', $c->name, $m) ? (int) $m[0] : 999999, mb_strtolower($c->name)))
            ->values();
    }

    /**
     * Every student being moved must be on the live roll of the session being closed.
     * The screen only lists those, but a stale tab or a repeated submit can post
     * students who were already promoted or have graduated - and those used to be
     * enrolled again, even a graduate back into a class.
     */
    private function assertOnCurrentRoll(array $studentIds): void
    {
        $ids = array_map('intval', $studentIds);
        $onRoll = StudentRecord::live()->whereIn('student_id', $ids)->pluck('student_id')->map(fn ($id) => (int) $id)->all();
        $missing = array_diff($ids, $onRoll);

        if ($missing) {
            throw ValidationException::withMessages([
                'student_ids' => count($missing).' of the selected students are no longer on the current roll (already promoted or graduated). Reload the list and try again.',
            ]);
        }
    }

    /**
     * PR-1: "promoting" within the session being closed is not a promotion (6A -> 6B in the same
     * year was reported as "Promotion done"). The target must be a LATER session.
     */
    private function assertLaterSession(int $toYearId): void
    {
        $current = AcademicYear::current();
        $to = AcademicYear::findOrFail($toYearId);

        if ($current && ($to->id === $current->id || $to->start_date <= $current->start_date)) {
            throw ValidationException::withMessages([
                'to_year_id' => __('a1.promo_later_session', ['current' => $current->title]),
            ]);
        }
    }

    /**
     * PR-1 / S-3: a class can be repeated or advanced by exactly one step - never skipped
     * (Class 6 straight to Class 10), never moved down - and a student who failed is not
     * moved up unless the operator ticks "promote failed students anyway".
     *
     * @param  array<int,array{status:string,exam:?string}>  $outcomes
     */
    private function assertSensibleMove(array $studentIds, int $toClassId, array $outcomes, bool $includeFailed): void
    {
        $ordered = $this->orderedClasses();
        $to = SchoolClass::allYears()->findOrFail($toClassId);
        $toIndex = $ordered->search(fn ($c) => $c->id === $to->id || $c->id === (int) $to->template_id || $c->name === $to->name);

        $records = StudentRecord::live()->whereIn('student_id', array_map('intval', $studentIds))->get();

        foreach ($records as $record) {
            $fromIndex = $ordered->search(fn ($c) => $c->id === (int) $record->class_id);

            if ($fromIndex === false || $toIndex === false) {
                continue; // a class outside the active session's list: nothing to compare against
            }

            $step = $toIndex - $fromIndex;

            if ($step < 0) {
                throw ValidationException::withMessages(['to_class_id' => __('a1.promo_no_demotion')]);
            }

            if ($step > 1) {
                throw ValidationException::withMessages(['to_class_id' => __('a1.promo_no_jump', ['from' => $ordered[$fromIndex]->name, 'to' => $ordered[$toIndex]->name])]);
            }
        }

        if (! $includeFailed) {
            $failedMovingUp = collect($studentIds)->filter(function ($id) use ($records, $outcomes, $ordered, $toIndex) {
                $record = $records->firstWhere('student_id', (int) $id);
                $fromIndex = $record ? $ordered->search(fn ($c) => $c->id === (int) $record->class_id) : false;

                return ($outcomes[(int) $id]['status'] ?? 'N') === 'F' && $fromIndex !== false && $toIndex !== false && $toIndex > $fromIndex;
            });

            if ($failedMovingUp->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'student_ids' => __('a1.promo_failed_blocked', ['n' => $failedMovingUp->count()]),
                ]);
            }
        }
    }

    /**
     * The class and section to enrol into in the target session: the same class and
     * section of THAT session. A session that was never set up has none, which is
     * said plainly instead of filing the student under a class the session cannot see.
     *
     * @return array{0:int,1:int}
     */
    private function placementInYear(int $toYearId, int $classId, int $sectionId): array
    {
        $class = SchoolClass::allYears()->findOrFail($classId);
        $section = Section::allYears()->findOrFail($sectionId);

        if ((int) $class->academic_year_id !== $toYearId) {
            $class = SchoolClass::allYears()->where('academic_year_id', $toYearId)
                ->where(fn ($q) => $q->where('template_id', $class->id)->orWhere('name', $class->name))
                ->orderByRaw('template_id is null')
                ->first();
        }

        if ((int) $section->academic_year_id !== $toYearId) {
            $section = Section::allYears()->where('academic_year_id', $toYearId)->where('name', $section->name)->first();
        }

        if (! $class || ! $section) {
            throw ValidationException::withMessages([
                'to_year_id' => 'That session has no matching class or section yet. Open Academic Years and copy the structure into it first.',
            ]);
        }

        return [(int) $class->id, (int) $section->id];
    }
}
