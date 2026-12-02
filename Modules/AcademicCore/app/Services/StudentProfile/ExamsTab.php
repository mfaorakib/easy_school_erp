<?php

namespace Modules\AcademicCore\Services\StudentProfile;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Examination\Models\Exam;
use Modules\Foundation\Models\AcademicYear;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\Mark;

/**
 * Exam results across every session, and the subject-by-subject marks of one exam.
 * Exams, schedules, marks and results are all stored per session, so every read bypasses
 * the active-session scope and filters on the session explicitly.
 */
final class ExamsTab
{
    /**
     * The student's three most recent results (any session), newest first, with the exam's name.
     * Memoised: the KPI strip and the overview both read it.
     *
     * @return \Illuminate\Support\Collection<int,array{result:ExamResult,exam:string}>
     */
    public static function recent(ProfileContext $ctx)
    {
        return $ctx->remember('exam_recent', function () use ($ctx) {
            // newest session first (by its start date, not by row id), then the newest result within it
            $results = ExamResult::allYears()->where('student_id', $ctx->student->id)
                ->orderByDesc(AcademicYear::query()->select('start_date')->whereColumn('academic_years.id', 'exam_results.academic_year_id'))
                ->orderByDesc('id')->limit(3)->get();
            $names = Lookups::names(Exam::class, $results->pluck('exam_id'));

            return $results->map(fn ($r) => ['result' => $r, 'exam' => $names[$r->exam_id] ?? '—'])->values();
        });
    }

    /** The student's most recent result (any session), with the exam's name. */
    public static function latest(ProfileContext $ctx): ?array
    {
        return self::recent($ctx)->first();
    }

    public static function data(ProfileContext $ctx, Request $request): array
    {
        $studentId = $ctx->student->id;
        $scope = fn () => ExamResult::allYears()
            ->where('student_id', $studentId)
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId));

        $summary = DB::table('exam_results')
            ->where('student_id', $studentId)->whereNull('deleted_at')
            ->when($ctx->yearId, fn ($q) => $q->where('academic_year_id', $ctx->yearId))
            ->selectRaw('count(*) as n, coalesce(sum(is_pass), 0) as passed, avg(gpa) as avg_gpa, max(gpa) as best_gpa')
            ->first();

        $results = $scope()
            ->orderByDesc('academic_year_id')->orderByDesc('id')
            ->paginate(10, ['*'], 'res_page')
            ->withQueryString();

        $items = $results->getCollection();
        $examNames = Lookups::names(Exam::class, $items->pluck('exam_id'));
        $classNames = Lookups::classes($items->pluck('class_id'));
        $sectionNames = Lookups::sections($items->pluck('section_id'));

        // The exam whose subject marks are shown: the one asked for (when it is the student's), else the newest.
        $wanted = (int) $request->query('exam', 0);
        $selected = ($wanted ? $scope()->where('exam_id', $wanted)->orderByDesc('id')->first() : null)
            ?? $scope()->orderByDesc('academic_year_id')->orderByDesc('id')->first();

        return [
            'summary' => $summary,
            'results' => $results,
            'examNames' => $examNames,
            'classNames' => $classNames,
            'sectionNames' => $sectionNames,
            'selected' => $selected,
            'selectedName' => $selected ? (Lookups::names(Exam::class, [$selected->exam_id])[$selected->exam_id] ?? '—') : null,
            'marks' => $selected ? self::subjectMarks($selected) : collect(),
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int,array{subject:string,full:float,theory:?float,practical:?float,obtained:?float,absent:bool,passed:?bool,has_practical:bool}>
     */
    private static function subjectMarks(ExamResult $result)
    {
        $schedules = ExamSchedule::allYears()
            ->where('exam_id', $result->exam_id)
            ->where('class_id', $result->class_id)->where('section_id', $result->section_id)
            ->orderBy('subject_id')
            ->get();

        $marks = Mark::allYears()
            ->where('exam_id', $result->exam_id)->where('student_id', $result->student_id)
            ->get()->keyBy('subject_id');

        $subjects = Lookups::subjects($schedules->pluck('subject_id')->merge($marks->keys()));

        // A mark with no schedule row (schedule since removed) still shows, measured against nothing.
        $rows = $schedules->map(function (ExamSchedule $s) use ($marks, $subjects) {
            $mark = $marks->get($s->subject_id);
            $absent = $mark ? (bool) $mark->is_absent : true;
            $hasPractical = $s->hasPractical();
            $theory = $mark ? (float) $mark->marks_obtained : null;
            $practical = $mark && $mark->practical_marks !== null ? (float) $mark->practical_marks : null;
            $obtained = $theory === null ? null : $theory + ($hasPractical ? (float) ($practical ?? 0) : 0.0);

            $passed = null;
            if (! $absent && $theory !== null) {
                $passed = $theory >= (float) $s->pass_mark
                    && (! $hasPractical || (float) ($practical ?? 0) >= (float) ($s->practical_pass_mark ?? 0));
            }

            return [
                'subject' => $subjects[$s->subject_id] ?? '—',
                'full' => $s->combinedFullMark(),
                'theory' => $theory,
                'practical' => $hasPractical ? $practical : null,
                'obtained' => $obtained,
                'absent' => $absent,
                'passed' => $absent ? false : $passed,
                'has_practical' => $hasPractical,
            ];
        });

        $scheduled = $schedules->pluck('subject_id');
        $orphans = $marks->reject(fn ($m, $subjectId) => $scheduled->contains($subjectId))->map(fn ($m) => [
            'subject' => $subjects[$m->subject_id] ?? '—',
            'full' => 0.0,
            'theory' => (float) $m->marks_obtained,
            'practical' => $m->practical_marks !== null ? (float) $m->practical_marks : null,
            'obtained' => (float) $m->marks_obtained + (float) ($m->practical_marks ?? 0),
            'absent' => (bool) $m->is_absent,
            'passed' => null,
            'has_practical' => $m->practical_marks !== null,
        ]);

        return $rows->concat($orphans)->values();
    }
}
