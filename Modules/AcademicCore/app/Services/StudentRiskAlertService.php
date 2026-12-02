<?php

namespace Modules\AcademicCore\Services;

use App\Models\User;
use App\Notifications\StudentAtRisk;
use Illuminate\Support\Facades\Notification;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\StudentRiskAlert;

/**
 * The daily scan behind `students:risk-scan`: finds every student with a CRITICAL early-warning
 * flag and tells their class teacher(s) once.
 *
 * "Once" is kept in student_risk_alerts, one row per (student, flag). A flag that is still
 * critical on the next scan is not announced again; one that stops being critical is closed, and
 * if it later turns critical again that is a new episode and is announced again. A critical flag
 * of a student whose class has no class teacher yet stays unannounced and is retried by the next
 * scan, so assigning a teacher later still delivers it.
 */
class StudentRiskAlertService
{
    public function __construct(private readonly StudentRiskService $risk) {}

    /**
     * @return array{critical:int, opened:int, cleared:int, students:int, teachers:int, no_teacher:int}
     */
    public function run(bool $dryRun = false): array
    {
        $flags = $this->risk->scan(null, true);

        /** @var array<int,array<string,array>> $critical student id => code => flag */
        $critical = [];
        foreach ($flags as $studentId => $list) {
            foreach ($list as $flag) {
                if ($flag['severity'] === 'critical') {
                    $critical[$studentId][$flag['code']] = $flag;
                }
            }
        }

        $alerts = StudentRiskAlert::query()->get()->groupBy('student_id')->map(fn ($rows) => $rows->keyBy('code'));

        $opened = 0;
        $cleared = 0;
        /** @var array<int,array<string,array>> $pending announcements still owed */
        $pending = [];
        /** @var array<int,array<string,StudentRiskAlert>> $rowsOf the alert row of each pending announcement */
        $rowsOf = [];

        foreach ($critical as $studentId => $byCode) {
            foreach ($byCode as $code => $flag) {
                $row = $alerts[$studentId][$code] ?? null;

                if ($row !== null && $row->cleared_at === null) {
                    if ($row->notified_at === null) {
                        $pending[$studentId][$code] = $flag;      // still owed (no class teacher last time)
                        $rowsOf[$studentId][$code] = $row;
                    }

                    continue;
                }

                $opened++;
                $pending[$studentId][$code] = $flag;

                if ($dryRun) {
                    continue;
                }

                $attributes = ['severity' => 'critical', 'since' => $flag['since'], 'notified_at' => null, 'cleared_at' => null];
                $rowsOf[$studentId][$code] = $row !== null
                    ? tap($row)->update($attributes)
                    : StudentRiskAlert::create(['student_id' => $studentId, 'code' => $code] + $attributes);
            }
        }

        foreach ($alerts as $studentId => $rows) {
            foreach ($rows as $code => $row) {
                if ($row->cleared_at === null && ! isset($critical[$studentId][$code])) {
                    $cleared++;
                    if (! $dryRun) {
                        $row->update(['cleared_at' => now()]);
                    }
                }
            }
        }

        [$teachers, $unreachable] = $this->announce($pending, $rowsOf, $dryRun);

        return [
            'critical' => array_sum(array_map('count', $critical)),
            'opened' => $opened,
            'cleared' => $cleared,
            'students' => count($pending),
            'teachers' => $teachers,
            'no_teacher' => $unreachable,
        ];
    }

    /**
     * Send one notification per class teacher listing their newly critical students.
     *
     * @param  array<int,array<string,array>>  $pending
     * @param  array<int,array<string,StudentRiskAlert>>  $rowsOf
     * @return array{0:int,1:int} [teachers notified, students nobody could be told about]
     */
    private function announce(array $pending, array $rowsOf, bool $dryRun): array
    {
        if ($pending === []) {
            return [0, 0];
        }

        $studentIds = array_keys($pending);
        $names = Student::query()->whereIn('id', $studentIds)->pluck('full_name', 'id');
        $teachersOf = $this->classTeachers($studentIds);

        $perTeacher = [];
        $unreachable = 0;

        foreach ($pending as $studentId => $byCode) {
            $users = $teachersOf[$studentId] ?? [];
            if ($users === []) {
                $unreachable++;

                continue;
            }

            foreach ($users as $user) {
                $perTeacher[$user->id]['user'] = $user;
                $perTeacher[$user->id]['students'][$studentId] = [
                    'id' => $studentId,
                    'name' => (string) ($names[$studentId] ?? '#'.$studentId),
                    'flags' => array_values(array_map(fn ($f) => $f['label'], $byCode)),
                ];
            }

            if (! $dryRun) {
                foreach ($rowsOf[$studentId] ?? [] as $row) {
                    $row->update(['notified_at' => now()]);
                }
            }
        }

        if (! $dryRun) {
            foreach ($perTeacher as $entry) {
                Notification::send($entry['user'], new StudentAtRisk(array_values($entry['students'])));
            }
        }

        return [count($perTeacher), $unreachable];
    }

    /**
     * The login accounts of each student's class teachers (class + section of the live enrollment).
     *
     * @param  array<int>  $studentIds
     * @return array<int,list<User>>
     */
    private function classTeachers(array $studentIds): array
    {
        $placement = StudentRecord::live()->whereIn('student_id', $studentIds)->get(['student_id', 'class_id', 'section_id']);

        $slots = ClassTeacherAssignment::query()->where('is_active', true)
            ->whereIn('class_id', $placement->pluck('class_id')->unique())
            ->with('teachers')->get()
            ->mapWithKeys(fn ($slot) => [$slot->class_id.'-'.$slot->section_id => $slot->teachers]);

        $users = User::query()
            ->whereIn('id', $slots->flatten(1)->pluck('user_id')->filter()->unique())
            ->where('is_active', true)->get()->keyBy('id');

        $out = [];
        foreach ($placement as $record) {
            $teachers = $slots[$record->class_id.'-'.$record->section_id] ?? collect();
            $out[$record->student_id] = $teachers->map(fn ($t) => $users[$t->user_id] ?? null)->filter()->unique('id')->values()->all();
        }

        return $out;
    }
}
