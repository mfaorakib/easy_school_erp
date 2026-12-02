<?php

namespace Modules\GuardianPortal\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\AcademicCore\Models\Student;
use Modules\Attendance\Services\AttendanceService;
use Modules\Communication\Models\Notice;
use Modules\Examination\Models\ExamResult;
use Modules\Examination\Services\ExamRoutineService;

/**
 * Read-only helpers that feed the portal's dashboard and layout: the headline
 * numbers for one child (attendance, latest result, next exam), the notices a
 * session may see, "which child is the page about", and a paginator for lists
 * the underlying services return as plain collections.
 *
 * Nothing here writes, and nothing here widens access: callers still pass only
 * students that GuardianPortalService::children() already resolved.
 */
class PortalOverviewService
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly ExamRoutineService $routine,
    ) {}

    /**
     * The child the current page is "about": the one in the URL, else the one
     * picked with ?child=, else the one the guardian looked at last, else the
     * first. Remembered in the session so the bottom-bar "Child" tab returns
     * to the same student after a visit to Fees or Notices.
     *
     * @param  Collection<int, Student>  $children
     */
    public function activeChild(Collection $children, ?Request $request = null): ?Student
    {
        $request ??= request();

        $fromRequest = (int) ($request->route('student') ?: $request->query('child'));
        $chosen = $fromRequest ? $children->firstWhere('id', $fromRequest) : null;

        if ($chosen && $request->hasSession()) {
            $request->session()->put('portal.child', $chosen->id);
        }

        if ($chosen) {
            return $chosen;
        }

        $remembered = $request->hasSession() ? (int) $request->session()->get('portal.child') : 0;

        return ($remembered ? $children->firstWhere('id', $remembered) : null) ?? $children->first();
    }

    /**
     * Headline numbers for one child.
     *
     * @return array{attendance: array{percent: float, present: int, total: int}, result: ?ExamResult, next_exam: mixed}
     */
    public function for(Student $student): array
    {
        $history = $this->attendance->historyForStudent($student->id);

        return [
            'attendance' => [
                'percent' => (float) $history['percent'],
                'present' => (int) $history['present'],
                'total' => (int) $history['total'],
            ],
            'result' => $this->latestResult($student),
            'next_exam' => $this->nextExam($student),
        ];
    }

    /** Same query shape as PortalResultController, so the card and the page agree. */
    private function latestResult(Student $student): ?ExamResult
    {
        return ExamResult::allYears()
            ->where('student_id', $student->id)
            ->with(['exam' => fn ($q) => $q->withoutGlobalScopes()->with('type')])
            ->orderByDesc('exam_id')
            ->first();
    }

    /** The nearest paper that has not happened yet, across this class's latest exams. */
    private function nextExam(Student $student): mixed
    {
        $today = today();
        $best = null;

        foreach ($this->routine->examsForStudent($student)->take(3) as $exam) {
            $next = $this->routine->forStudent($student, $exam->id)
                ->first(fn ($row) => $row->exam_date && $row->exam_date->gte($today));

            if ($next && (! $best || $next->exam_date->lt($best->exam_date))) {
                $next->setRelation('exam', $exam);
                $best = $next;
            }
        }

        return $best;
    }

    /** The newest notices this session's role may read. */
    public function latestNotices(User $user, int $limit = 3): Collection
    {
        $role = $user->getRoleNames()->first() ?? 'all';

        return Notice::published()
            ->forRole($role)
            ->latest('notice_date')
            ->limit($limit)
            ->get();
    }

    /** Page an in-memory list (the service layer hands some lists back un-paged). */
    public function paginate(Collection $items, int $perPage = 15, ?Request $request = null): LengthAwarePaginator
    {
        $request ??= request();
        $page = max(1, (int) $request->query('page', 1));

        return new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }
}
