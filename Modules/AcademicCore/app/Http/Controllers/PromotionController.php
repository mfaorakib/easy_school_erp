<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Support\Context;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Services\PromotionService;
use Modules\Examination\Models\ExamResult;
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

        $students = collect();
        if ($fromClass && $fromSection) {
            // Live enrollments in the active year for this class/section.
            $records = StudentRecord::live()
                ->where('class_id', $fromClass)
                ->where('section_id', $fromSection)
                ->with('student')
                ->get();
            $students = $records->map(fn ($r) => $r->student)->filter()->values();
        }

        return view('academiccore::promotion.create', [
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'years' => AcademicYear::orderByDesc('id')->get(),
            'fromClass' => $fromClass,
            'fromSection' => $fromSection,
            'students' => $students,
            // Who failed this year, so the list can say so before anyone is moved up.
            'failedIds' => $this->studentsWhoFailedThisYear($students->pluck('id')->all())->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'to_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'to_class_id' => ['required', 'integer', 'exists:classes,id'],
            'to_section_id' => ['required', 'integer', 'exists:sections,id'],
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'exists:students,id'],
        ]);

        $this->assertOnCurrentRoll($data['student_ids']);

        // The classes on this screen belong to the session being closed; the student
        // is enrolled in the SAME class of the session being opened.
        [$toClassId, $toSectionId] = $this->placementInYear((int) $data['to_year_id'], (int) $data['to_class_id'], (int) $data['to_section_id']);

        $failedStudentIds = $this->studentsWhoFailedThisYear($data['student_ids']);

        $items = array_map(fn ($id) => [
            'student_id' => (int) $id,
            'class_id' => $toClassId,
            'section_id' => $toSectionId,
            'result' => $failedStudentIds->contains((int) $id) ? 'F' : 'P',
        ], $data['student_ids']);

        $result = $this->service->promote(
            Context::academicYearId(),
            (int) $data['to_year_id'],
            $items,
        );

        return redirect()->route('academic.students.index')->with(
            'status',
            "Promotion done — promoted: {$result['promoted']}, skipped: {$result['skipped']}."
        );
    }

    /**
     * Student ids (from the given list) with at least one failed ExamResult
     * in the currently-active academic year — the promotion batch itself
     * doesn't decide pass/fail, it just records what Examination already
     * computed, so the audit trail (student_promotions.result_status) can
     * tell a genuine promotion apart from a repeat instead of always saying
     * "P" regardless of how the student actually did.
     */
    private function studentsWhoFailedThisYear(array $studentIds): Collection
    {
        return ExamResult::whereIn('student_id', $studentIds)
            ->where('is_pass', false)
            ->pluck('student_id')
            ->unique();
    }

    /**
     * Terminal-class finishers (e.g. Class 10 / SSC) leave the roll instead
     * of moving to a next class — no to_year/to_class/to_section is asked
     * for, since graduate() intentionally creates no new enrollment.
     */
    public function graduate(Request $request)
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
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

        return redirect()->route('academic.students.index')->with(
            'status',
            "Graduation done — graduated: {$result['graduated']}, skipped: {$result['skipped']}."
        );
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
