<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Modules\Access\Enums\Role;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Services\ExamResultService;
use Modules\HumanResource\Models\Staff;

class MarksController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.marks.enter'),
        ];
    }

    public function __construct(private readonly ExamResultService $service) {}

    public function index(Request $request)
    {
        $examId = $request->integer('exam_id') ?: null;
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;
        $subjectId = $request->integer('subject_id') ?: null;

        $taught = $this->taughtBy($request);

        $roster = [];
        $schedule = null;
        $subjects = collect();
        if ($examId && $classId && $sectionId) {
            $subjects = ExamSchedule::where('exam_id', $examId)->where('class_id', $classId)
                ->where('section_id', $sectionId)->with('subject')->get();

            // A subject teacher is offered only the papers they teach in this class/section.
            if ($taught !== null) {
                $subjects = $subjects->filter(fn ($s) => $this->mayEnter($taught, $classId, $sectionId, (int) $s->subject_id))->values();
            }

            if ($subjectId) {
                $schedule = $subjects->firstWhere('subject_id', $subjectId);
                $roster = $schedule ? $this->service->marksRoster($examId, $classId, $sectionId, $subjectId) : [];
            }
        }

        $classes = SchoolClass::active()->orderBy('name')->get();
        $sections = Section::active()->orderBy('name')->get();
        if ($taught !== null) {
            $classes = $classes->whereIn('id', $taught->pluck('class_id')->unique()->all())->values();
            $sections = $sections->whereIn('id', $taught->pluck('section_id')->unique()->all())->values();
        }

        return view('examination::marks.index', [
            'exams' => Exam::active()->orderBy('name')->get(),
            'classes' => $classes,
            'sections' => $sections,
            'subjects' => $subjects,
            'examId' => $examId,
            'classId' => $classId,
            'sectionId' => $sectionId,
            'subjectId' => $subjectId,
            'schedule' => $schedule,
            'roster' => $roster,
            'restricted' => $taught !== null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->whereNull('deleted_at')],
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->whereNull('deleted_at')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->whereNull('deleted_at')],
            'marks' => ['array'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'practical' => ['array'],
            'practical.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'absent' => ['array'],
        ]);

        // A subject teacher may only file marks for the subject they are assigned to teach
        // in this class/section; an admin is unrestricted.
        $taught = $this->taughtBy($request);
        abort_if(
            $taught !== null && ! $this->mayEnter($taught, (int) $data['class_id'], (int) $data['section_id'], (int) $data['subject_id']),
            403,
            __('a5.marks_not_your_subject'),
        );

        // The subject's full mark bounds every entered mark. Because the max is
        // dynamic (per schedule) it can't be expressed as a static wildcard rule,
        // so validate each entered mark explicitly against this schedule.
        $schedule = ExamSchedule::where('exam_id', $data['exam_id'])
            ->where('class_id', $data['class_id'])
            ->where('section_id', $data['section_id'])
            ->where('subject_id', $data['subject_id'])
            ->first();

        if (! $schedule) {
            return back()->withInput()->withErrors([
                'subject_id' => 'No exam schedule found for the selected subject.',
            ]);
        }

        $fullMark = (float) $schedule->full_mark;
        $absent = (array) $request->input('absent', []);
        $errors = [];
        foreach ((array) $request->input('marks', []) as $studentId => $mark) {
            // Absent students, or blank cells, legitimately have no mark.
            if (! empty($absent[$studentId] ?? null) || $mark === null || $mark === '') {
                continue;
            }
            if (! is_numeric($mark) || (float) $mark < 0 || (float) $mark > $fullMark) {
                $errors["marks.$studentId"] = "Each mark must be a number between 0 and {$fullMark}.";
            }
        }

        // The practical paper has its own ceiling, so it is bounded separately --
        // 25 out of a 25-mark practical is valid even where the theory allows 75.
        // A practical mark posted for a subject with no practical is rejected
        // rather than quietly stored, since nothing would ever display it.
        $practicalFull = (float) ($schedule->practical_full_mark ?? 0);
        foreach ((array) $request->input('practical', []) as $studentId => $mark) {
            if (! empty($absent[$studentId] ?? null) || $mark === null || $mark === '') {
                continue;
            }
            if (! $schedule->hasPractical()) {
                $errors["practical.$studentId"] = 'This subject has no practical component.';
            } elseif (! is_numeric($mark) || (float) $mark < 0 || (float) $mark > $practicalFull) {
                $errors["practical.$studentId"] = "Each practical mark must be a number between 0 and {$practicalFull}.";
            }
        }

        // A practical mark with no theory mark beside it would be saved as theory 0.
        foreach ((array) $request->input('practical', []) as $studentId => $mark) {
            $theory = $request->input("marks.$studentId");
            if (! empty($absent[$studentId] ?? null) || $mark === null || $mark === '') {
                continue;
            }
            if ($theory === null || $theory === '') {
                $errors["marks.$studentId"] = 'Enter the theory mark as well as the practical mark.';
            }
        }

        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        $rows = [];
        foreach ($request->input('marks', []) as $studentId => $mark) {
            $isAbsent = ! empty($request->input("absent.$studentId"));

            // An absent student sat nothing, so any marks typed beside the
            // ticked box are dropped. Otherwise the record read "absent" and
            // "30 marks" at once, and which one a report showed depended on
            // who read it.
            $rows[$studentId] = [
                'marks' => $isAbsent ? null : $mark,
                'practical' => ! $isAbsent && $schedule->hasPractical() ? $request->input("practical.$studentId") : null,
                'absent' => $isAbsent,
            ];
        }

        $this->service->saveMarks($data['exam_id'], $data['class_id'], $data['section_id'], $data['subject_id'], $rows);

        return redirect()->route('exam.marks.index', $request->only('exam_id', 'class_id', 'section_id', 'subject_id'))
            ->with('status', 'Marks saved.');
    }

    /**
     * What the signed-in user may enter marks for: null when unrestricted (super admin,
     * admin, or any account that is not a subject teacher), otherwise the (class, section,
     * subject) triples of their own subject assignments this year.
     *
     * @return Collection<int, SubjectAssignment>|null
     */
    private function taughtBy(Request $request): ?Collection
    {
        $user = $request->user();

        if (! $user->hasRole(Role::Teacher->value) || $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value])) {
            return null;
        }

        $staffId = Staff::where('user_id', $user->id)->value('id');

        if (! $staffId) {
            return collect();
        }

        return SubjectAssignment::where('teacher_id', $staffId)->where('is_active', true)
            ->get(['class_id', 'section_id', 'subject_id']);
    }

    private function mayEnter(Collection $taught, int $classId, int $sectionId, int $subjectId): bool
    {
        return $taught->contains(fn ($a) => (int) $a->class_id === $classId
            && (int) $a->section_id === $sectionId
            && (int) $a->subject_id === $subjectId);
    }
}
