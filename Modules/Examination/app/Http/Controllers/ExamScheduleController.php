<?php

namespace Modules\Examination\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamSchedule;

class ExamScheduleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['index']),
            new Middleware('permission:examination.create', only: ['store']),
        ];
    }

    public function index(Request $request)
    {
        $examId = $request->integer('exam_id') ?: null;
        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $subjects = collect();
        $existing = collect();
        if ($examId && $classId && $sectionId) {
            $subjects = $this->eligibleSubjects($classId, $sectionId, $examId);
            $existing = ExamSchedule::where('exam_id', $examId)->where('class_id', $classId)
                ->where('section_id', $sectionId)->get()->keyBy('subject_id');
        }

        return view('examination::schedules.index', [
            'exams' => Exam::active()->orderBy('name')->get(),
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'examId' => $examId,
            'classId' => $classId,
            'sectionId' => $sectionId,
            'subjects' => $subjects,
            'existing' => $existing,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'exam_id' => ['required', 'integer', Rule::exists('exams', 'id')->whereNull('deleted_at')],
            // A class or section that has been deleted can still be found by a bare
            // `exists:` rule, which let a schedule be filed against a class that no
            // longer appears anywhere.
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->whereNull('deleted_at')],
            'include' => ['array'],
            'full_mark' => ['array'],
            'pass_mark' => ['array'],
            'exam_date' => ['array'],
            'start_time' => ['array'],
            'end_time' => ['array'],
            'room' => ['array'],
            'practical_date' => ['array'],
            'practical_start_time' => ['array'],
            'practical_end_time' => ['array'],
            'practical_full_mark' => ['array'],
            'practical_pass_mark' => ['array'],
            'exam_date.*' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2101-01-01'],
            'start_time.*' => ['nullable', 'date_format:H:i'],
            'end_time.*' => ['nullable', 'date_format:H:i'],
            'room.*' => ['nullable', 'string', 'max:50'],
            'full_mark.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'pass_mark.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'practical_date.*' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2101-01-01'],
            'practical_start_time.*' => ['nullable', 'date_format:H:i'],
            'practical_end_time.*' => ['nullable', 'date_format:H:i'],
            'practical_full_mark.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'practical_pass_mark.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        $this->assertSubjectsBelongToClass($data);

        // "after:" cannot reach a sibling whose name is keyed by subject id, so
        // the end-after-start check is done per row here. Without it a paper
        // could be saved ending before it starts, and every duration on every
        // screen would then read as blank with nothing explaining why.
        $this->assertTimesOrdered($request);
        $this->assertMarksSensible($request);

        DB::transaction(function () use ($request, $data) {
            $practicalSubjects = Subject::where('is_active', true)->pluck('has_practical', 'id');
            $subjects = $practicalSubjects->keys();
            foreach ($subjects as $sid) {
                $included = ! empty($data['include'][$sid]);
                $query = ExamSchedule::where('exam_id', $data['exam_id'])->where('class_id', $data['class_id'])
                    ->where('section_id', $data['section_id'])->where('subject_id', $sid);

                if (! $included) {
                    $query->delete();

                    continue;
                }

                // A practical sitting is only stored for a subject that has one,
                // so un-ticking the flag on the subject cannot leave orphaned
                // practical times behind on an old schedule row.
                $hasPractical = (bool) ($practicalSubjects[$sid] ?? false);

                $attributes = [
                    'exam_date' => $request->input("exam_date.$sid") ?: null,
                    'start_time' => $request->input("start_time.$sid") ?: null,
                    'end_time' => $request->input("end_time.$sid") ?: null,
                    'room' => $request->input("room.$sid") ?: null,
                    'full_mark' => $request->input("full_mark.$sid", 100),
                    'pass_mark' => $request->input("pass_mark.$sid", 33),
                    'practical_date' => $hasPractical ? ($request->input("practical_date.$sid") ?: null) : null,
                    'practical_start_time' => $hasPractical ? ($request->input("practical_start_time.$sid") ?: null) : null,
                    'practical_end_time' => $hasPractical ? ($request->input("practical_end_time.$sid") ?: null) : null,
                    'practical_full_mark' => $hasPractical ? ($request->input("practical_full_mark.$sid") ?: null) : null,
                    'practical_pass_mark' => $hasPractical ? ($request->input("practical_pass_mark.$sid") ?: null) : null,
                ];

                // Un-ticking a subject soft-deletes its row, but the unique index on
                // (exam, class, section, subject) still covers it - so ticking the same
                // subject again used to insert a second row and fail with a 500. Bring
                // the old row back instead.
                $row = ExamSchedule::withTrashed()
                    ->where('exam_id', $data['exam_id'])->where('class_id', $data['class_id'])
                    ->where('section_id', $data['section_id'])->where('subject_id', $sid)
                    ->first();

                if ($row) {
                    if ($row->trashed()) {
                        $row->restore();
                    }
                    $row->update($attributes);
                } else {
                    ExamSchedule::create([
                        'exam_id' => $data['exam_id'], 'class_id' => $data['class_id'],
                        'section_id' => $data['section_id'], 'subject_id' => $sid,
                    ] + $attributes);
                }
            }
        });

        return redirect()->route('exam.schedules.index', $request->only('exam_id', 'class_id', 'section_id'))
            ->with('status', 'Schedule saved.');
    }

    /**
     * Rejects any row whose end time is not after its start time, for both the
     * theory and the practical sitting.
     */
    private function assertTimesOrdered(Request $request): void
    {
        $errors = [];

        foreach ([['start_time', 'end_time'], ['practical_start_time', 'practical_end_time']] as [$startKey, $endKey]) {
            foreach ((array) $request->input($endKey, []) as $sid => $end) {
                $start = $request->input("$startKey.$sid");

                if (! $start || ! $end || strtotime($end) > strtotime($start)) {
                    continue;
                }

                $errors["$endKey.$sid"] = __('validation.after', [
                    'attribute' => __('ui.end_time'),
                    'date' => __('ui.start_time'),
                ]);
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * A ticked paper needs a full mark above zero, and a pass mark that can
     * actually be reached. Without this a pass mark of 60 on a 50-mark paper
     * saved quietly and then made every student fail that subject. Only ticked
     * rows are checked — an un-ticked row is being removed, so its leftover
     * numbers don't matter.
     */
    private function assertMarksSensible(Request $request): void
    {
        $errors = [];

        foreach (array_keys((array) $request->input('include', [])) as $sid) {
            if (empty($request->input("include.$sid"))) {
                continue;
            }

            $full = $request->input("full_mark.$sid");
            $pass = $request->input("pass_mark.$sid");

            if (is_numeric($full) && (float) $full <= 0) {
                $errors["full_mark.$sid"] = 'Full mark must be greater than 0.';
            } elseif (is_numeric($full) && is_numeric($pass) && (float) $pass > (float) $full) {
                $errors["pass_mark.$sid"] = 'Pass mark cannot be higher than the full mark.';
            }

            $practicalFull = $request->input("practical_full_mark.$sid");
            $practicalPass = $request->input("practical_pass_mark.$sid");

            if (is_numeric($practicalFull) && is_numeric($practicalPass) && (float) $practicalPass > (float) $practicalFull) {
                $errors["practical_pass_mark.$sid"] = 'Practical pass mark cannot be higher than the practical full mark.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The subjects a class/section can be examined in: the ones assigned to it. A class
     * whose subjects were never assigned (neither for this section nor for any section of
     * the class) falls back to every active subject, so a school that has not set up its
     * curriculum can still schedule. Subjects already scheduled for this exam stay listed
     * so an old row can still be seen and removed.
     *
     * @return Collection<int, Subject>
     */
    private function eligibleSubjects(int $classId, int $sectionId, ?int $examId = null): Collection
    {
        $assigned = SubjectAssignment::where('class_id', $classId)->where('section_id', $sectionId)
            ->where('is_active', true)->pluck('subject_id');

        if ($assigned->isEmpty()) {
            $assigned = SubjectAssignment::where('class_id', $classId)->where('is_active', true)->pluck('subject_id');
        }

        $query = Subject::where('is_active', true)->orderBy('name');

        if ($assigned->isNotEmpty()) {
            $scheduled = $examId
                ? ExamSchedule::where('exam_id', $examId)->where('class_id', $classId)->where('section_id', $sectionId)->pluck('subject_id')
                : collect();

            $query->whereIn('id', $assigned->merge($scheduled)->unique()->values());
        }

        return $query->get();
    }

    /** A ticked subject has to be one this class is actually taught (see eligibleSubjects()). */
    private function assertSubjectsBelongToClass(array $data): void
    {
        $eligible = $this->eligibleSubjects((int) $data['class_id'], (int) $data['section_id'], (int) $data['exam_id'])->pluck('id')->all();
        $errors = [];

        foreach ((array) ($data['include'] ?? []) as $sid => $on) {
            if (! empty($on) && ! in_array((int) $sid, $eligible, true)) {
                $errors["include.$sid"] = __('a5.subject_not_in_class');
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
