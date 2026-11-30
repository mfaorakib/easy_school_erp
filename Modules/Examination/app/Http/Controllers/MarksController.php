<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Services\ExamResultService;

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

        $roster = [];
        $schedule = null;
        $subjects = collect();
        if ($examId && $classId && $sectionId) {
            $subjects = ExamSchedule::where('exam_id', $examId)->where('class_id', $classId)
                ->where('section_id', $sectionId)->with('subject')->get();
            if ($subjectId) {
                $schedule = $subjects->firstWhere('subject_id', $subjectId);
                $roster = $this->service->marksRoster($examId, $classId, $sectionId, $subjectId);
            }
        }

        return view('examination::marks.index', [
            'exams' => Exam::active()->orderBy('name')->get(),
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'subjects' => $subjects,
            'examId' => $examId,
            'classId' => $classId,
            'sectionId' => $sectionId,
            'subjectId' => $subjectId,
            'schedule' => $schedule,
            'roster' => $roster,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'class_id' => ['required', 'integer', 'exists:classes,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'marks' => ['array'],
            'marks.*' => ['nullable', 'numeric'],
            'practical' => ['array'],
            'practical.*' => ['nullable', 'numeric'],
            'absent' => ['array'],
        ]);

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
}
