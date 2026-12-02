<?php

namespace Modules\Homework\Services;

use App\Core\Support\Context;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\Access\Enums\Role;
use Modules\Foundation\Models\AcademicYear;
use Modules\Homework\Models\NotebookCheck;
use Modules\Homework\Models\NotebookCheckStudent;
use Modules\HumanResource\Models\Staff;

/**
 * Notebook (copy / khata) checks: who looked through which class's notebooks, and when.
 *
 * Three jobs live here so the controllers stay thin:
 *   - WHO may do what: a subject teacher sees and records only their own checks, and only for
 *     a class + section + subject they are assigned to; admin-level users see and record all.
 *   - recording a check, either per student (the count is derived from the rows) or as a
 *     class-level "I checked 28 of 40" quick count, with the duplicate / bounds rules;
 *   - the read side: a teacher's summary (summaryFor) and the coverage report (coverage).
 */
class NotebookCheckService
{
    /** @var array<int,?int> */
    private array $staffIds = [];

    /** @var array<int,string>|null */
    private ?array $staffOptions = null;

    // ------------------------------------------------------------------ who

    /**
     * Admin-level = sees every check and may record for any teacher / class / subject.
     * The only restricted user is a subject teacher: the teacher role without an admin role
     * (the same rule the marks-entry screen uses).
     */
    public function seesAll(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return ! $user->hasRole(Role::Teacher->value)
            || $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]);
    }

    /** The staff row behind a login (a teacher is a staff whose user holds the teacher role). */
    public function staffIdOf(?User $user): ?int
    {
        if (! $user) {
            return null;
        }

        if (! array_key_exists($user->id, $this->staffIds)) {
            $this->staffIds[$user->id] = Staff::where('user_id', $user->id)->value('id');
        }

        return $this->staffIds[$user->id];
    }

    /** Restrict a NotebookCheck query to the rows $user is allowed to see. */
    public function visibleTo(Builder $query, ?User $user): Builder
    {
        if ($this->seesAll($user)) {
            return $query;
        }

        $staffId = $this->staffIdOf($user);

        return $staffId ? $query->by($staffId) : $query->whereRaw('1 = 0');
    }

    public function mayAccess(NotebookCheck $check, ?User $user): bool
    {
        return $this->seesAll($user) || ($check->teacher_id !== null && (int) $check->teacher_id === $this->staffIdOf($user));
    }

    // ------------------------------------------------- what a teacher teaches

    /** @return Collection<int,SubjectAssignment> this year's active (class, section, subject) of a teacher */
    public function assignmentsOf(int $staffId): Collection
    {
        return SubjectAssignment::where('teacher_id', $staffId)->where('is_active', true)
            ->get(['class_id', 'section_id', 'subject_id']);
    }

    public function teaches(int $staffId, int $classId, int $sectionId, int $subjectId): bool
    {
        return SubjectAssignment::where('teacher_id', $staffId)->where('is_active', true)
            ->where('class_id', $classId)->where('section_id', $sectionId)->where('subject_id', $subjectId)
            ->exists();
    }

    /**
     * Classes to offer. A restricted teacher gets only the classes they teach; everyone else all
     * active classes.
     *
     * @return array<int,string>
     */
    public function classOptions(?int $onlyForStaffId = null, bool $restricted = false): array
    {
        $query = SchoolClass::active()->orderBy('position')->orderBy('name');

        if ($restricted) {
            $query->whereIn('id', $onlyForStaffId ? $this->assignmentsOf($onlyForStaffId)->pluck('class_id')->unique()->all() : []);
        }

        return $query->pluck('name', 'id')->all();
    }

    /**
     * Sections of a class. Falls back to every active section when the class has none linked
     * yet (older data), unless the user is a restricted teacher, who gets the sections they teach.
     *
     * @return array<int,string>
     */
    public function sectionOptions(?int $classId, ?int $onlyForStaffId = null, bool $restricted = false): array
    {
        if (! $classId) {
            return [];
        }

        if ($restricted) {
            $ids = $onlyForStaffId
                ? $this->assignmentsOf($onlyForStaffId)->where('class_id', $classId)->pluck('section_id')->unique()->all()
                : [];

            return Section::active()->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all();
        }

        $linked = Section::active()
            ->whereIn('id', DB::table('class_sections')->where('class_id', $classId)->select('section_id'))
            ->orderBy('name')->pluck('name', 'id')->all();

        return $linked ?: Section::active()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Subjects to offer for a class (+ section). With a teacher in play the ones that teacher is
     * assigned to come first / alone: a restricted teacher sees only those; an admin sees them
     * as a "teaches" group above "other subjects", so any subject can still be recorded.
     *
     * @return array<int|string,mixed> a flat [id => name] list, or [group => [id => name]]
     */
    public function subjectOptions(?int $classId, ?int $sectionId, ?int $teacherStaffId, bool $restricted): array
    {
        $taught = [];
        if ($teacherStaffId && $classId) {
            $assignments = $this->assignmentsOf($teacherStaffId)->where('class_id', $classId);
            if ($sectionId) {
                $assignments = $assignments->where('section_id', $sectionId);
            }
            $taught = $assignments->pluck('subject_id')->unique()->all();
        }

        $all = Subject::active()->orderBy('name')->pluck('name', 'id')->all();
        $mine = array_intersect_key($all, array_flip($taught));

        if ($restricted) {
            return $mine;
        }

        if ($mine === []) {
            return $all;
        }

        return [
            __('p7.subjects_taught') => $mine,
            __('p7.subjects_other') => array_diff_key($all, $mine),
        ];
    }

    /** @return array<int,string> staff (active) a check can be recorded for */
    public function staffOptions(): array
    {
        return $this->staffOptions ??= Staff::with('user:id,name')->where('is_active', true)->orderBy('full_name')
            ->get(['id', 'user_id', 'full_name', 'first_name', 'last_name'])
            ->mapWithKeys(fn (Staff $s) => [$s->id => $s->displayName()])->all();
    }

    // ---------------------------------------------------------------- roster

    /**
     * The students currently on a class + section's roll (live enrolment), in roll order.
     * Two queries however many students there are.
     *
     * @return Collection<int,array{student:\Modules\AcademicCore\Models\Student, roll_no:?int}>
     */
    public function roster(int $classId, int $sectionId): Collection
    {
        return StudentRecord::live()
            ->where('class_id', $classId)->where('section_id', $sectionId)
            ->with('student:id,admission_no,full_name,first_name,last_name')
            ->orderBy('roll_no')->orderBy('id')
            ->get()
            ->filter(fn ($r) => $r->student !== null)
            ->map(fn ($r) => ['student' => $r->student, 'roll_no' => $r->roll_no])
            ->values();
    }

    // -------------------------------------------------------------- duplicates

    /** An existing live check with the same teacher, date, class, section, subject and kind. */
    public function duplicateOf(?int $teacherId, string $date, int $classId, int $sectionId, int $subjectId, string $kind, ?int $ignoreId = null): ?NotebookCheck
    {
        return NotebookCheck::query()
            ->where('teacher_id', $teacherId)
            ->whereDate('check_date', $date)
            ->where('class_id', $classId)->where('section_id', $sectionId)->where('subject_id', $subjectId)
            ->where('kind', $kind)
            ->when($ignoreId, fn ($q, $id) => $q->where('id', '!=', $id))
            ->first();
    }

    // ----------------------------------------------------------------- record

    /**
     * Validate the business rules and write a new check.
     *
     * $data comes from the controller's request validation:
     *   check_date, kind, remarks, mode (detail|quick), checked_count (quick),
     *   teacher_id, class_id, section_id, subject_id,
     *   status[studentId], remark[studentId], marks[studentId], grade[studentId] (detail).
     *
     * @throws ValidationException when a rule refuses it
     */
    public function create(User $actor, array $data): NotebookCheck
    {
        $plan = $this->plan($actor, null, $data);

        return DB::transaction(function () use ($actor, $plan) {
            $check = NotebookCheck::create($plan['header'] + ['recorded_by' => $actor->id]);
            $this->writeRows($check, $plan['rows']);

            return $check;
        });
    }

    /**
     * Change an existing check. Teacher, class, section and subject are fixed once recorded
     * (record it again for the right class); date, kind, remarks, the count / per-student rows move.
     */
    public function update(User $actor, NotebookCheck $check, array $data): NotebookCheck
    {
        $plan = $this->plan($actor, $check, $data);

        return DB::transaction(function () use ($check, $plan) {
            $check->update($plan['header']);
            $this->writeRows($check, $plan['rows']);

            return $check;
        });
    }

    /**
     * @return array{header:array<string,mixed>, rows:?list<array<string,mixed>>}  rows null = quick count
     */
    private function plan(User $actor, ?NotebookCheck $existing, array $data): array
    {
        $scoped = ! $this->seesAll($actor);

        if ($existing) {
            $teacherId = $existing->teacher_id;
            $classId = (int) $existing->class_id;
            $sectionId = (int) $existing->section_id;
            $subjectId = (int) $existing->subject_id;
        } else {
            $teacherId = $scoped ? $this->staffIdOf($actor) : (isset($data['teacher_id']) ? (int) $data['teacher_id'] : null);
            $classId = (int) $data['class_id'];
            $sectionId = (int) $data['section_id'];
            $subjectId = (int) $data['subject_id'];

            if (! $teacherId) {
                $this->fail('teacher_id', $scoped ? 'p7.err_no_staff' : 'p7.err_teacher_required');
            }
        }

        $date = (string) $data['check_date'];
        $kind = (string) $data['kind'];
        $detail = ($data['mode'] ?? 'detail') === 'detail';

        // 1. The day must fall inside the active academic year.
        $year = AcademicYear::find(Context::academicYearId());
        if ($year && ($date < $year->start_date->toDateString() || $date > $year->end_date->toDateString())) {
            $this->fail('check_date', 'p7.err_outside_year', [
                'from' => $year->start_date->format('d M Y'), 'to' => $year->end_date->format('d M Y'),
            ]);
        }

        // 2. A subject teacher records only what they teach.
        if (! $existing && $scoped && ! $this->teaches($teacherId, $classId, $sectionId, $subjectId)) {
            $this->fail('subject_id', 'p7.err_not_assigned');
        }

        // 3. There has to be a class to check: the section's live roll.
        $roster = $this->roster($classId, $sectionId);
        if (! $existing && $roster->isEmpty()) {
            $this->fail('section_id', 'p7.err_no_students');
        }

        // 4. The same check is not recorded twice.
        if ($this->duplicateOf($teacherId, $date, $classId, $sectionId, $subjectId, $kind, $existing?->id)) {
            $this->fail('check_date', 'p7.err_duplicate');
        }

        $header = [
            'check_date' => $date,
            'kind' => $kind,
            'remarks' => filled($data['remarks'] ?? null) ? trim((string) $data['remarks']) : null,
        ];
        if (! $existing) {
            $header += ['teacher_id' => $teacherId, 'class_id' => $classId, 'section_id' => $sectionId, 'subject_id' => $subjectId];
        }

        if ($detail) {
            $rows = $this->detailRows($existing, $roster, $data);

            if ($rows === []) {
                $this->fail('status', 'p7.err_no_rows');
            }

            // The count is what the rows say; nobody types it.
            $header['checked_count'] = collect($rows)->whereIn('status', NotebookCheckStudent::COUNTED)->count();
            $header['total_students'] = $existing ? count($rows) : $roster->count();

            return ['header' => $header, 'rows' => $rows];
        }

        // Quick count: class-level only, no per-student rows.
        $total = $existing ? (int) $existing->total_students : $roster->count();
        $count = (int) ($data['checked_count'] ?? 0);

        if ($count > $total) {
            $this->fail('checked_count', 'p7.err_count_over', ['total' => $total]);
        }

        $header['checked_count'] = $count;
        $header['total_students'] = $total;

        return ['header' => $header, 'rows' => null];
    }

    /**
     * The per-student rows to store: only students who are on the roll (or already had a row on
     * this very check), nothing invented by posting an id.
     *
     * @return list<array<string,mixed>>
     */
    private function detailRows(?NotebookCheck $existing, Collection $roster, array $data): array
    {
        $allowed = $roster->map(fn ($r) => (int) $r['student']->id)->flip();

        if ($existing) {
            foreach ($existing->students()->pluck('student_id') as $id) {
                $allowed[(int) $id] = true;
            }
        }

        $rows = [];
        foreach ((array) ($data['status'] ?? []) as $studentId => $status) {
            $studentId = (int) $studentId;
            if (! isset($allowed[$studentId]) || ! in_array($status, NotebookCheckStudent::STATUSES, true)) {
                continue;
            }

            $marks = $data['marks'][$studentId] ?? null;

            $rows[$studentId] = [
                'student_id' => $studentId,
                'status' => $status,
                'remark' => filled($data['remark'][$studentId] ?? null) ? trim((string) $data['remark'][$studentId]) : null,
                'marks' => ($marks === null || $marks === '') ? null : round((float) $marks, 2),
                'grade' => filled($data['grade'][$studentId] ?? null) ? trim((string) $data['grade'][$studentId]) : null,
            ];
        }

        return array_values($rows);
    }

    /** Replace a check's per-student rows (none for a quick count) in one delete + one insert. */
    private function writeRows(NotebookCheck $check, ?array $rows): void
    {
        $check->students()->delete();

        if (! $rows) {
            return;
        }

        $now = now();
        NotebookCheckStudent::insert(array_map(
            fn ($r) => $r + ['notebook_check_id' => $check->id, 'created_at' => $now, 'updated_at' => $now],
            $rows,
        ));
    }

    /** @return never */
    private function fail(string $field, string $key, array $replace = []): void
    {
        throw ValidationException::withMessages([$field => __($key, $replace)]);
    }

    // ------------------------------------------------------- teacher summary

    /**
     * What one staff member has checked, for a teacher's profile page.
     *
     * @param  string|null  $from  Y-m-d, inclusive (null = from the start of the year)
     * @param  string|null  $to  Y-m-d, inclusive (null = up to now)
     * @param  int  $last  how many of the most recent checks to return in `recent`
     * @param  bool  $allYears  count every academic year instead of the active one
     * @return array{
     *     total:int, classes:int, class_sections:int, students_checked:int, last_check_date:?string,
     *     per_class:Collection<int,array{class_id:int,class_name:string,checks:int,last_check_date:?string,sections:list<array{section_id:int,section_name:string,checks:int,last_check_date:?string}>}>,
     *     recent:Collection<int,NotebookCheck>
     * }
     */
    public function summaryFor(int $staffId, ?string $from = null, ?string $to = null, int $last = 10, bool $allYears = false): array
    {
        $base = fn () => ($allYears ? NotebookCheck::allYears() : NotebookCheck::query())->by($staffId)->between($from, $to);

        $groups = $base()
            ->selectRaw('class_id, section_id, COUNT(*) as checks, SUM(checked_count) as students_checked, MAX(check_date) as last_check_date')
            ->groupBy('class_id', 'section_id')
            ->get();

        $classNames = SchoolClass::withoutGlobalScopes()->withTrashed()->whereIn('id', $groups->pluck('class_id')->unique())->pluck('name', 'id');
        $sectionNames = Section::withoutGlobalScopes()->withTrashed()->whereIn('id', $groups->pluck('section_id')->unique())->pluck('name', 'id');

        $perClass = $groups->groupBy('class_id')->map(function (Collection $rows, $classId) use ($classNames, $sectionNames) {
            return [
                'class_id' => (int) $classId,
                'class_name' => (string) ($classNames[$classId] ?? '#'.$classId),
                'checks' => (int) $rows->sum('checks'),
                'last_check_date' => $rows->max('last_check_date') ? Carbon::parse($rows->max('last_check_date'))->toDateString() : null,
                'sections' => $rows->map(fn ($r) => [
                    'section_id' => (int) $r->section_id,
                    'section_name' => (string) ($sectionNames[$r->section_id] ?? '#'.$r->section_id),
                    'checks' => (int) $r->checks,
                    'last_check_date' => $r->last_check_date ? Carbon::parse($r->last_check_date)->toDateString() : null,
                ])->sortBy('section_name')->values()->all(),
            ];
        })->sortBy('class_name')->values();

        $lastDate = $groups->max('last_check_date');

        return [
            'total' => (int) $groups->sum('checks'),
            'classes' => $groups->pluck('class_id')->unique()->count(),
            'class_sections' => $groups->count(),
            'students_checked' => (int) $groups->sum('students_checked'),
            'last_check_date' => $lastDate ? Carbon::parse($lastDate)->toDateString() : null,
            'per_class' => $perClass,
            'recent' => $base()->with(['schoolClass', 'section', 'subject'])
                ->latest('check_date')->latest('id')->limit(max(1, $last))->get(),
        ];
    }

    // --------------------------------------------------------- coverage report

    /**
     * The head teacher's view: who checked how much, and which class / section / subject has gone
     * unchecked for more than $days days.
     *
     * - `teachers`: one row per teacher who checked anything in [from, to].
     * - `gaps`: one row per (class, section, subject) that is taught (a subject assignment this
     *   year) or has ever been checked, with its last check and how many days ago that was;
     *   `status` is never | stale (last check older than $days) | ok.
     *
     * @param  array{staff_id?:?int,class_id?:?int,from?:?string,to?:?string}  $filters
     * @return array{teachers:list<array<string,mixed>>, gaps:list<array<string,mixed>>, summary:array<string,int>, days:int}
     */
    public function coverage(array $filters = [], int $days = 14): array
    {
        $days = max(1, min(365, $days));
        $staffId = $filters['staff_id'] ?? null;
        $classId = $filters['class_id'] ?? null;
        $today = Carbon::today();

        $scope = fn (Builder $q) => $q
            ->when($staffId, fn ($q, $id) => $q->by($id))
            ->when($classId, fn ($q, $id) => $q->where('class_id', $id));

        // Per teacher x class x section x subject, inside the report window.
        $byTeacher = $scope(NotebookCheck::query())
            ->between($filters['from'] ?? null, $filters['to'] ?? null)
            ->selectRaw('teacher_id, class_id, section_id, subject_id, COUNT(*) as checks, SUM(checked_count) as students_checked, MAX(check_date) as last_check_date')
            ->groupBy('teacher_id', 'class_id', 'section_id', 'subject_id')
            ->get();

        // Last check per class x section x subject over the whole year (the gap clock does not care about the window).
        $lastChecks = $scope(NotebookCheck::query())
            ->selectRaw('class_id, section_id, subject_id, COUNT(*) as checks, MAX(check_date) as last_check_date')
            ->groupBy('class_id', 'section_id', 'subject_id')
            ->get()
            ->keyBy(fn ($r) => $this->key($r->class_id, $r->section_id, $r->subject_id));

        // What is taught: one entry per class x section x subject, with who teaches it.
        $assignments = SubjectAssignment::where('is_active', true)
            ->when($staffId, fn ($q, $id) => $q->where('teacher_id', $id))
            ->when($classId, fn ($q, $id) => $q->where('class_id', $id))
            ->get(['class_id', 'section_id', 'subject_id', 'teacher_id'])
            ->groupBy(fn ($a) => $this->key($a->class_id, $a->section_id, $a->subject_id));

        $classNames = SchoolClass::withoutGlobalScopes()->withTrashed()
            ->whereIn('id', $byTeacher->pluck('class_id')->merge($lastChecks->pluck('class_id'))->merge($assignments->flatten()->pluck('class_id'))->unique())
            ->pluck('name', 'id');
        $sectionNames = Section::withoutGlobalScopes()->withTrashed()
            ->whereIn('id', $byTeacher->pluck('section_id')->merge($lastChecks->pluck('section_id'))->merge($assignments->flatten()->pluck('section_id'))->unique())
            ->pluck('name', 'id');
        $subjectNames = Subject::withoutGlobalScopes()->withTrashed()
            ->whereIn('id', $byTeacher->pluck('subject_id')->merge($lastChecks->pluck('subject_id'))->merge($assignments->flatten()->pluck('subject_id'))->unique())
            ->pluck('name', 'id');
        $staffNames = Staff::withTrashed()->with('user:id,name')
            ->whereIn('id', $byTeacher->pluck('teacher_id')->merge($assignments->flatten()->pluck('teacher_id'))->filter()->unique())
            ->get(['id', 'user_id', 'full_name', 'first_name', 'last_name'])
            ->mapWithKeys(fn (Staff $s) => [$s->id => $s->displayName()]);

        $label = fn ($c, $s, $sub) => ($classNames[$c] ?? '#'.$c).' · '.($sectionNames[$s] ?? '#'.$s).' · '.($subjectNames[$sub] ?? '#'.$sub);
        $daysSince = fn (?string $date) => $date ? (int) Carbon::parse($date)->startOfDay()->diffInDays($today, false) : null;

        // ---- teachers
        $teachers = $byTeacher->groupBy('teacher_id')->map(function (Collection $rows, $teacherId) use ($staffNames, $label, $daysSince) {
            $last = $rows->max('last_check_date');

            return [
                'staff_id' => $teacherId ? (int) $teacherId : null,
                'name' => (string) ($staffNames[$teacherId] ?? '—'),
                'checks' => (int) $rows->sum('checks'),
                'students_checked' => (int) $rows->sum('students_checked'),
                'class_count' => $rows->pluck('class_id')->unique()->count(),
                'targets' => $rows->sortByDesc('checks')->map(fn ($r) => $label($r->class_id, $r->section_id, $r->subject_id).' ('.$r->checks.')')->values()->all(),
                'last_check_date' => $last ? Carbon::parse($last)->toDateString() : null,
                'days_since' => $daysSince($last ? Carbon::parse($last)->toDateString() : null),
            ];
        })->sortByDesc('checks')->values()->all();

        // ---- gaps: everything taught, plus anything checked that is no longer assigned
        $keys = $assignments->keys()->merge($lastChecks->keys())->unique();
        $gaps = $keys->map(function ($key) use ($assignments, $lastChecks, $classNames, $sectionNames, $subjectNames, $staffNames, $daysSince, $days) {
            [$c, $s, $sub] = array_map('intval', explode('-', $key));
            $last = $lastChecks->get($key);
            $lastDate = $last?->last_check_date ? Carbon::parse($last->last_check_date)->toDateString() : null;
            $since = $daysSince($lastDate);

            $teachers = ($assignments->get($key) ?? collect())->pluck('teacher_id')->filter()->unique()
                ->map(fn ($id) => $staffNames[$id] ?? null)->filter()->values()->all();

            return [
                'class_id' => $c, 'section_id' => $s, 'subject_id' => $sub,
                'class' => (string) ($classNames[$c] ?? '#'.$c),
                'section' => (string) ($sectionNames[$s] ?? '#'.$s),
                'subject' => (string) ($subjectNames[$sub] ?? '#'.$sub),
                'teachers' => $teachers,
                'checks' => (int) ($last->checks ?? 0),
                'last_check_date' => $lastDate,
                'days_since' => $since,
                'status' => $lastDate === null ? 'never' : ($since > $days ? 'stale' : 'ok'),
            ];
        })
            // Never checked first, then the longest-neglected, then the rest by name.
            ->sortBy(fn ($g) => [$g['status'] === 'never' ? 0 : ($g['status'] === 'stale' ? 1 : 2), -($g['days_since'] ?? PHP_INT_MAX), $g['class'], $g['section'], $g['subject']])
            ->values()->all();

        return [
            'teachers' => $teachers,
            'gaps' => $gaps,
            'days' => $days,
            'summary' => [
                'checks' => (int) $byTeacher->sum('checks'),
                'teachers' => count($teachers),
                'tracked' => count($gaps),
                'never' => collect($gaps)->where('status', 'never')->count(),
                'stale' => collect($gaps)->where('status', 'stale')->count(),
                'ok' => collect($gaps)->where('status', 'ok')->count(),
            ],
        ];
    }

    private function key(mixed $classId, mixed $sectionId, mixed $subjectId): string
    {
        return (int) $classId.'-'.(int) $sectionId.'-'.(int) $subjectId;
    }
}
