<?php

namespace Modules\AcademicCore\Services;

use App\Core\Support\Context;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Support\OptionalSchema;
use Modules\Fees\Models\FeeCarryForward;
use Modules\Fees\Models\StudentFine;
use Modules\Fees\Services\FeeService;
use Modules\Foundation\Services\SettingService;

/**
 * Brothers and sisters, and what the whole family owes.
 *
 * "Sibling" is what the rest of the system already means by it: students linked to the SAME
 * guardian row. Admission matches a new child to an existing guardian by the mobile / e-mail the
 * parent typed (StudentAdmissionService::findGuardianByContact) and editing a guardian updates
 * every child under it, so `guardian_id` IS the family. Inactive students and those who have
 * graduated stay in the family (they are marked); students in the trash do not.
 *
 * Money is never recomputed here: each child's figures are FeeService::ledgersFor() — the
 * per-assignment balance() the fee-collect screen, the dashboard and the reminders add up —
 * summed. billed = net payable after discounts, paid = settled (payments + waivers - refunds
 * of tuition), due = what is still owed. Ad-hoc fines still pending and any amount carried
 * forward from an earlier session are shown beside, not folded into, the due figure.
 */
class FamilyService
{
    public function __construct(
        private readonly FeeService $fees,
        private readonly SettingService $settings,
    ) {}

    /**
     * The other children of this student's guardian (never the student), oldest admission first.
     *
     * @return Collection<int,Student>
     */
    public function siblingsOf(Student $student): Collection
    {
        if (! $student->guardian_id) {
            return collect();
        }

        return Student::query()
            ->where('guardian_id', $student->guardian_id)
            ->whereKeyNot($student->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * The whole family of a student: one row per child (the student first) plus family totals.
     *
     * @return array{
     *   guardian: mixed, has_family: bool, siblings_count: int, currency: string, fees_included: bool,
     *   members: list<array<string,mixed>>,
     *   totals: array{billed: float, paid: float, due: float, fines_pending: float, carried: float}
     * }
     */
    public function familySummary(Student $student, bool $withFees = true): array
    {
        $student->loadMissing('guardian');
        $siblings = $this->siblingsOf($student);
        $students = collect([$student])->concat($siblings)->values();
        $ids = $students->pluck('id')->all();

        $placements = $this->placements($ids);
        $attendance = $this->attendance($ids);
        $graduates = $this->alumniIds($ids);
        $ledgers = $withFees ? $this->fees->ledgersFor($ids) : [];
        $fines = $withFees ? $this->pendingFines($ids) : [];
        $carried = $withFees ? $this->carriedForward($ids) : [];

        $members = [];
        $totals = ['billed' => 0.0, 'paid' => 0.0, 'due' => 0.0, 'fines_pending' => 0.0, 'carried' => 0.0];

        foreach ($students as $member) {
            $lines = $ledgers[$member->id] ?? [];
            $billed = round(collect($lines)->sum(fn ($l) => $l['balance']['net']), 2);
            $paid = round(collect($lines)->sum(fn ($l) => $l['balance']['settled']), 2);
            $due = round(collect($lines)->sum(fn ($l) => $l['balance']['due']), 2);
            $place = $placements[$member->id] ?? null;

            $members[] = [
                'student' => $member,
                'is_self' => $member->id === $student->id,
                'status' => ! $member->is_active ? 'inactive' : (($place['graduated'] ?? false) || in_array($member->id, $graduates, true) ? 'graduated' : 'active'),
                'class' => $place['class'] ?? null,
                'section' => $place['section'] ?? null,
                'roll' => $place['roll'] ?? null,
                'attendance' => $attendance[$member->id]['percent'] ?? null,
                'attendance_days' => $attendance[$member->id]['total'] ?? 0,
                'lines' => $lines,
                'billed' => $billed,
                'paid' => $paid,
                'due' => $due,
                'fines_pending' => (float) ($fines[$member->id] ?? 0),
                'carried' => (float) ($carried[$member->id] ?? 0),
            ];

            $totals['billed'] += $billed;
            $totals['paid'] += $paid;
            $totals['due'] += $due;
            $totals['fines_pending'] += (float) ($fines[$member->id] ?? 0);
            $totals['carried'] += (float) ($carried[$member->id] ?? 0);
        }

        return [
            'guardian' => $student->guardian,
            'has_family' => $siblings->isNotEmpty(),
            'siblings_count' => $siblings->count(),
            'currency' => (string) ($this->settings->get('currency_symbol') ?: '৳'),
            'fees_included' => $withFees,
            'members' => $members,
            'totals' => array_map(fn ($v) => round($v, 2), $totals),
        ];
    }

    /**
     * Each student's class / section / roll: the live enrollment if there is one, otherwise the
     * most recent they held (a promoted-out or graduated child still has a class to show).
     *
     * @param  array<int>  $ids
     * @return array<int,array{class:?string,section:?string,roll:?int,graduated:bool}>
     */
    private function placements(array $ids): array
    {
        $records = StudentRecord::allYears()
            ->whereIn('student_id', $ids)
            ->orderByDesc('academic_year_id')->orderByDesc('id')
            ->get();

        // Classes and sections are cloned per session, so an old record points at a row the
        // active-year scope would hide.
        $classes = SchoolClass::withoutGlobalScopes()->whereIn('id', $records->pluck('class_id')->unique())->pluck('name', 'id');
        $sections = Section::withoutGlobalScopes()->whereIn('id', $records->pluck('section_id')->unique())->pluck('name', 'id');

        $out = [];
        foreach ($records->groupBy('student_id') as $studentId => $rows) {
            $record = $rows->first(fn ($r) => ! $r->is_promote) ?? $rows->first();
            $out[$studentId] = [
                'class' => $classes[$record->class_id] ?? null,
                'section' => $sections[$record->section_id] ?? null,
                'roll' => $record->roll_no,
                'graduated' => (bool) $record->is_graduate,
            ];
        }

        return $out;
    }

    /**
     * Daily attendance this session: present (P, L, half day) over marked school days (holidays
     * are not school days).
     *
     * @param  array<int>  $ids
     * @return array<int,array{percent:float,total:int}>
     */
    private function attendance(array $ids): array
    {
        $yearId = Context::academicYearId();

        $rows = DB::table('student_attendances')
            ->whereNull('deleted_at')->whereNull('subject_id')->where('status', '!=', 'H')
            ->when($yearId, fn ($q) => $q->where('academic_year_id', $yearId))
            ->whereIn('student_id', $ids)
            ->selectRaw("student_id, COUNT(*) AS total, SUM(status IN ('P','L','F')) AS present")
            ->groupBy('student_id')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[$row->student_id] = [
                'percent' => round((int) $row->present / max(1, (int) $row->total) * 100, 1),
                'total' => (int) $row->total,
            ];
        }

        return $out;
    }

    /** @param array<int> $ids  @return list<int> */
    private function alumniIds(array $ids): array
    {
        if (! OptionalSchema::has('alumni')) {
            return [];
        }

        return DB::table('alumni')->whereNull('deleted_at')->whereIn('student_id', $ids)->pluck('student_id')->map(fn ($i) => (int) $i)->all();
    }

    /** @param array<int> $ids  @return array<int,float> */
    private function pendingFines(array $ids): array
    {
        return StudentFine::query()
            ->whereIn('student_id', $ids)
            ->where('is_collected', false)->whereNull('waived_at')
            ->selectRaw('student_id, SUM(amount) AS total')
            ->groupBy('student_id')
            ->pluck('total', 'student_id')
            ->map(fn ($v) => (float) $v)->all();
    }

    /** @param array<int> $ids  @return array<int,float> */
    private function carriedForward(array $ids): array
    {
        return FeeCarryForward::query()
            ->whereIn('student_id', $ids)
            ->selectRaw('student_id, SUM(amount - paid) AS total')
            ->groupBy('student_id')
            ->pluck('total', 'student_id')
            ->map(fn ($v) => max(0.0, (float) $v))->all();
    }
}
