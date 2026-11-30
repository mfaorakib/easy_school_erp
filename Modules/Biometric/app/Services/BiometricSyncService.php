<?php

namespace Modules\Biometric\Services;

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Attendance\Enums\AttendanceStatus;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Attendance\Models\StudentAttendance;
use Modules\Biometric\Models\BiometricDevice;
use Modules\Biometric\Models\BiometricEnrollment;
use Modules\Biometric\Models\BiometricLog;
use Modules\Biometric\Support\ZktecoClient;
use Modules\HumanResource\Models\Staff;
use Modules\Settings\Services\SettingsService;

/**
 * Pulls raw punches off a device, stores them (deduped by the DB's unique
 * index), resolves each to a Student/Staff via BiometricEnrollment, and
 * fills in attendance for whoever punched — but ONLY ever via firstOrCreate,
 * so a teacher's/admin's own manual entry (made before or after the sync)
 * always wins. A biometric punch is positive evidence of presence, never
 * evidence of absence, so this never marks anyone "Absent" — it just fills
 * in a same-day gap when nobody has marked that person yet.
 */
class BiometricSyncService
{
    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{imported:int, staff_written:int, students_written:int} */
    public function syncDevice(BiometricDevice $device): array
    {
        $client = $this->makeClient($device);
        $imported = 0;

        try {
            $client->connect();
            $logs = $client->getAttendanceLogs();

            foreach ($logs as $entry) {
                try {
                    $log = BiometricLog::firstOrCreate(
                        [
                            'biometric_device_id' => $device->id,
                            'device_user_id' => $entry['device_user_id'],
                            'punch_time' => $entry['timestamp']->format('Y-m-d H:i:s'),
                        ],
                        [
                            'verify_mode' => $entry['status'] ?? null,
                            'punch_type' => $entry['punch'] ?? null,
                        ]
                    );
                } catch (QueryException $e) {
                    // One record the database will not take must not abort the
                    // sync of every good record after it - nor make the same
                    // sync fail again, identically, on every later run.
                    Log::warning('Biometric: skipped a punch the database rejected.', [
                        'device_id' => $device->id,
                        'device_user_id' => $entry['device_user_id'],
                        'error' => $e->getMessage(),
                    ]);

                    continue;
                }

                if ($log->wasRecentlyCreated) {
                    $imported++;
                    $this->resolveEnrollment($log, $device);
                }
            }

            $written = $this->writeAttendanceFromLogs($device);

            $device->update([
                'last_synced_at' => now(),
                'last_sync_status' => 'success',
                'last_sync_message' => "{$imported} new punch(es) imported.",
            ]);

            return ['imported' => $imported, 'staff_written' => $written['staff'], 'students_written' => $written['students']];
        } catch (\Throwable $e) {
            $device->update([
                'last_synced_at' => now(),
                'last_sync_status' => 'error',
                'last_sync_message' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            $client->disconnect();
        }
    }

    /** A seam so the sync can be exercised against a stand-in device. */
    protected function makeClient(BiometricDevice $device): ZktecoClient
    {
        return new ZktecoClient($device->ip_address, $device->port, $device->comm_key);
    }

    private function resolveEnrollment(BiometricLog $log, BiometricDevice $device): void
    {
        $enrollment = BiometricEnrollment::where('biometric_device_id', $device->id)
            ->where('device_user_id', $log->device_user_id)
            ->first();

        if ($enrollment) {
            $log->update([
                'enrollable_type' => $enrollment->enrollable_type,
                'enrollable_id' => $enrollment->enrollable_id,
            ]);
        }
    }

    /**
     * Re-links every orphan log matching a newly-created mapping, then tries
     * to fill in attendance from them. Called right after an admin maps a
     * previously-unrecognised device_user_id.
     */
    public function reprocessForEnrollment(BiometricEnrollment $enrollment): array
    {
        BiometricLog::where('biometric_device_id', $enrollment->biometric_device_id)
            ->where('device_user_id', $enrollment->device_user_id)
            ->whereNull('enrollable_type')
            ->update([
                'enrollable_type' => $enrollment->enrollable_type,
                'enrollable_id' => $enrollment->enrollable_id,
            ]);

        return $this->writeAttendanceFromLogs();
    }

    /** @return array{staff:int, students:int} */
    public function writeAttendanceFromLogs(?BiometricDevice $device = null): array
    {
        $query = BiometricLog::whereNotNull('enrollable_type')->whereNull('attendance_written_at');
        if ($device) {
            $query->where('biometric_device_id', $device->id);
        }

        $staffWritten = 0;
        $studentWritten = 0;

        $byPerson = $query->get()->groupBy(fn ($log) => $log->enrollable_type.':'.$log->enrollable_id);

        foreach ($byPerson as $personKey => $personLogs) {
            [$type, $id] = explode(':', $personKey, 2);
            $byDate = $personLogs->groupBy(fn ($log) => $log->punch_time->format('Y-m-d'));

            foreach ($byDate as $date => $dayLogs) {
                $firstPunch = $dayLogs->sortBy('punch_time')->first()->punch_time;

                $written = match ($type) {
                    Staff::class => $this->writeStaffAttendance((int) $id, $date, $firstPunch),
                    Student::class => $this->writeStudentAttendance((int) $id, $date, $firstPunch),
                    default => false,
                };

                // Mark processed either way — a skip means someone else's entry
                // already stands (or the student has no live enrollment), and
                // retrying that same day every sync would be pointless.
                BiometricLog::whereIn('id', $dayLogs->pluck('id'))->update(['attendance_written_at' => now()]);

                if ($written) {
                    $type === Staff::class ? $staffWritten++ : $studentWritten++;
                }
            }
        }

        return ['staff' => $staffWritten, 'students' => $studentWritten];
    }

    private function writeStaffAttendance(int $staffId, string $date, Carbon $firstPunch): bool
    {
        try {
            $attendance = StaffAttendance::firstOrCreate(
                ['staff_id' => $staffId, 'date' => $date],
                [
                    'status' => $this->decideStatus($firstPunch, 'staff'),
                    'note' => 'Auto-marked from biometric device punch at '.$firstPunch->format('H:i'),
                ]
            );

            return $attendance->wasRecentlyCreated;
        } catch (QueryException) {
            return false; // a manual entry landed first — leave it alone
        }
    }

    private function writeStudentAttendance(int $studentId, string $date, Carbon $firstPunch): bool
    {
        $record = StudentRecord::live()->where('student_id', $studentId)->first();
        if (! $record) {
            return false; // not currently enrolled (e.g. an alumnus wrongly mapped) — nothing sensible to write
        }

        try {
            $attendance = StudentAttendance::firstOrCreate(
                ['student_id' => $studentId, 'date' => $date, 'subject_id' => null],
                [
                    'class_id' => $record->class_id,
                    'section_id' => $record->section_id,
                    'academic_year_id' => $record->academic_year_id,
                    'status' => $this->decideStatus($firstPunch, 'student'),
                    'note' => 'Auto-marked from biometric device punch at '.$firstPunch->format('H:i'),
                ]
            );

            return $attendance->wasRecentlyCreated;
        } catch (QueryException) {
            return false; // a teacher already marked this student for the day — leave it alone
        }
    }

    private function decideStatus(Carbon $firstPunch, string $personType): string
    {
        $defaultStart = $personType === 'staff' ? '09:00' : '08:00';
        $startTime = $this->settings->get("biometric.{$personType}_day_start", $defaultStart);
        $grace = (int) $this->settings->get("biometric.{$personType}_late_grace_minutes", 15);

        $threshold = Carbon::parse($firstPunch->format('Y-m-d').' '.$startTime)->addMinutes($grace);

        return $firstPunch->lte($threshold) ? AttendanceStatus::Present->value : AttendanceStatus::Late->value;
    }
}
