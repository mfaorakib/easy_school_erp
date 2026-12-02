<?php

namespace Modules\HumanResource\Tests\Support;

use App\Models\User;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\ClassTeacherMember;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Models\DocumentSerial;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamDuty;
use Modules\Foundation\Models\AcademicYear;
use Modules\Homework\Models\Homework;
use Modules\Homework\Models\NotebookCheck;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\Leave\Models\LeaveApplication;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\TeacherEvaluation;
use Modules\Lesson\Models\Lesson;
use Modules\Lesson\Models\LessonTopic;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\PayslipItem;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\StaffExtraPayment;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\Classroom;
use Modules\Timetable\Models\ProxyClass;
use Modules\Timetable\Models\TimetableEntry;

/**
 * Builders for the staff-profile tests: real rows through the models and services, never seeders.
 * Needs Tests\TestCase (seedCore(), classAndSection(), actingAsRole()).
 */
trait ProfileFixtures
{
    protected function activeYear(): AcademicYear
    {
        return AcademicYear::query()->where('is_active', true)->firstOrFail();
    }

    /** A finished session the year before the running one. */
    protected function previousYear(): AcademicYear
    {
        $y = (int) $this->activeYear()->start_date->format('Y') - 1;

        return AcademicYear::query()->firstOrCreate(['title' => 'Last Session'], [
            'year' => $y, 'start_date' => $y.'-01-01', 'end_date' => $y.'-12-31', 'is_active' => false,
        ]);
    }

    protected function teacher(string $name = 'Rina', string $mobile = '01711000001', array $extra = []): Staff
    {
        return app(StaffService::class)->create($extra + [
            'first_name' => $name, 'last_name' => 'Teacher', 'role' => 'teacher', 'mobile' => $mobile,
            'is_active' => true, 'date_of_joining' => '2020-01-01',
        ]);
    }

    /** A user who may open staff profiles and ONLY the given extra permissions. */
    protected function userWith(array $permissions, string $username = 'limited'): User
    {
        $user = User::query()->create(['name' => 'Limited', 'username' => $username, 'password' => bcrypt('password'), 'is_active' => true]);
        $user->givePermissionTo(array_merge(['hr.view'], $permissions));

        return $user;
    }

    /**
     * Class + section + subject + period of a session (explicit academic_year_id, so a past session can be built
     * while another is running).
     *
     * @return array{class:SchoolClass,section:Section,subject:Subject,period:ClassPeriod,break:ClassPeriod,room:Classroom}
     */
    protected function school(AcademicYear $year, string $suffix = ''): array
    {
        $yid = $year->id;

        return [
            'class' => SchoolClass::create(['name' => 'Class Five'.$suffix, 'is_active' => true, 'academic_year_id' => $yid]),
            'section' => Section::create(['name' => 'A'.$suffix, 'is_active' => true, 'academic_year_id' => $yid]),
            'subject' => Subject::create(['name' => 'Mathematics'.$suffix, 'code' => 'MTH'.$suffix, 'is_active' => true, 'academic_year_id' => $yid]),
            'period' => ClassPeriod::create(['name' => 'Period 1', 'start_time' => '08:00', 'end_time' => '08:45', 'position' => 1, 'is_break' => false, 'is_active' => true, 'academic_year_id' => $yid]),
            'break' => ClassPeriod::create(['name' => 'Tiffin', 'start_time' => '08:45', 'end_time' => '09:00', 'position' => 2, 'is_break' => true, 'is_active' => true, 'academic_year_id' => $yid]),
            'room' => Classroom::create(['room_no' => '101'.$suffix, 'is_active' => true, 'academic_year_id' => $yid]),
        ];
    }

    /** The teacher teaches the class: a subject assignment and three weekly periods (+ class teacher when asked). */
    protected function teach(Staff $teacher, array $s, AcademicYear $year, bool $classTeacher = false): void
    {
        $yid = $year->id;
        SubjectAssignment::create(['class_id' => $s['class']->id, 'section_id' => $s['section']->id, 'subject_id' => $s['subject']->id, 'teacher_id' => $teacher->id, 'is_active' => true, 'academic_year_id' => $yid]);

        foreach (['monday', 'tuesday', 'thursday'] as $day) {
            TimetableEntry::create([
                'class_id' => $s['class']->id, 'section_id' => $s['section']->id, 'day' => $day, 'class_period_id' => $s['period']->id,
                'subject_id' => $s['subject']->id, 'teacher_id' => $teacher->id, 'classroom_id' => $s['room']->id, 'academic_year_id' => $yid,
            ]);
        }

        if ($classTeacher) {
            $a = ClassTeacherAssignment::create(['class_id' => $s['class']->id, 'section_id' => $s['section']->id, 'is_active' => true, 'academic_year_id' => $yid]);
            ClassTeacherMember::create(['class_teacher_assignment_id' => $a->id, 'teacher_id' => $teacher->id]);
        }
    }

    protected function proxy(array $s, AcademicYear $year, string $date, ?Staff $absent, Staff $substitute, string $status = 'taken', ?ClassPeriod $period = null): ProxyClass
    {
        return ProxyClass::create([
            'academic_year_id' => $year->id, 'date' => $date, 'class_id' => $s['class']->id, 'section_id' => $s['section']->id,
            'class_period_id' => ($period ?? $s['period'])->id, 'subject_id' => $s['subject']->id,
            'absent_teacher_id' => $absent?->id, 'substitute_teacher_id' => $substitute->id, 'reason' => 'leave', 'status' => $status,
        ]);
    }

    protected function notebook(Staff $teacher, array $s, AcademicYear $year, string $date, int $checked = 20): NotebookCheck
    {
        return NotebookCheck::create([
            'check_date' => $date, 'teacher_id' => $teacher->id, 'class_id' => $s['class']->id, 'section_id' => $s['section']->id,
            'subject_id' => $s['subject']->id, 'kind' => 'classwork', 'total_students' => 25, 'checked_count' => $checked, 'academic_year_id' => $year->id,
        ]);
    }

    protected function payslip(Staff $staff, AcademicYear $year, string $period, array $over = []): Payslip
    {
        $slip = Payslip::create($over + [
            'staff_id' => $staff->id, 'period' => $period, 'basic_salary' => 8000, 'gross_earnings' => 10000, 'total_deductions' => 500,
            'net_pay' => 9500, 'advance_deduction' => 0, 'status' => 'generated', 'academic_year_id' => $year->id,
        ]);

        PayslipItem::create(['payslip_id' => $slip->id, 'name' => 'Basic Salary', 'type' => 'earning', 'amount' => $slip->basic_salary]);

        return $slip;
    }

    protected function paid(Payslip $slip, string $on, string $method = 'cash'): Payslip
    {
        $slip->update(['status' => 'paid', 'paid_on' => $on, 'payment_method' => $method]);

        return $slip;
    }

    protected function extra(Staff $staff, array $over): StaffExtraPayment
    {
        return StaffExtraPayment::create($over + [
            'staff_id' => $staff->id, 'pay_date' => now()->toDateString(), 'kind' => 'bonus', 'quantity' => 1, 'rate' => 100, 'amount' => 100, 'status' => 'pending',
        ]);
    }

    protected function advance(Staff $staff, float $amount, array $over = []): SalaryAdvance
    {
        return SalaryAdvance::create($over + [
            'staff_id' => $staff->id, 'amount' => $amount, 'reason' => 'Medical', 'status' => 'approved', 'recovered_amount' => 0, 'requested_at' => now()->toDateString(),
        ]);
    }

    protected function duty(Staff $teacher, AcademicYear $year, string $date, string $status, Exam $exam, ?Classroom $room = null): ExamDuty
    {
        return ExamDuty::create([
            'exam_id' => $exam->id, 'duty_date' => $date, 'start_time' => '09:00', 'end_time' => '12:00', 'classroom_id' => $room?->id,
            'teacher_id' => $teacher->id, 'role' => 'invigilator', 'status' => $status, 'academic_year_id' => $year->id,
        ]);
    }

    /**
     * Everything a busy teacher leaves behind in the RUNNING session (and some in the previous one), so every tab has
     * something to show. Returns the pieces the tests assert against.
     *
     * @return array<string,mixed>
     */
    protected function busyTeacher(): array
    {
        $year = $this->activeYear();
        $prev = $this->previousYear();
        $now = now();
        $y = (int) $year->start_date->format('Y');

        $teacher = $this->teacher();
        $other = $this->teacher('Karim', '01711000002');

        $cur = $this->school($year);
        $this->teach($teacher, $cur, $year, classTeacher: true);
        $old = $this->school($prev, ' (old)');
        $this->teach($teacher, $old, $prev);

        // Students in the class this session.
        app(StudentAdmissionService::class)->admit(['first_name' => 'Kid One', 'class_id' => $cur['class']->id, 'section_id' => $cur['section']->id]);
        app(StudentAdmissionService::class)->admit(['first_name' => 'Kid Two', 'class_id' => $cur['class']->id, 'section_id' => $cur['section']->id]);

        // Proxy classes: given (2 live + 1 cancelled), received (1), and one in the previous session.
        $d = $now->copy();
        $period2 = ClassPeriod::create(['name' => 'Period 2', 'start_time' => '09:00', 'end_time' => '09:45', 'position' => 3, 'is_break' => false, 'is_active' => true, 'academic_year_id' => $year->id]);
        $period3 = ClassPeriod::create(['name' => 'Period 3', 'start_time' => '10:00', 'end_time' => '10:45', 'position' => 4, 'is_break' => false, 'is_active' => true, 'academic_year_id' => $year->id]);
        $period4 = ClassPeriod::create(['name' => 'Period 4', 'start_time' => '11:00', 'end_time' => '11:45', 'position' => 5, 'is_break' => false, 'is_active' => true, 'academic_year_id' => $year->id]);
        $this->proxy($cur, $year, $d->toDateString(), $other, $teacher, 'taken');
        $this->proxy($cur, $year, $d->toDateString(), $other, $teacher, 'assigned', $period2);
        $this->proxy($cur, $year, $d->toDateString(), $other, $teacher, 'cancelled', $period3);
        $this->proxy($cur, $year, $d->toDateString(), $teacher, $other, 'taken', $period4);
        $this->proxy($old, $prev, ($y - 1).'-06-15', $other, $teacher, 'taken');

        // Notebook checks: 2 now, 1 in the previous session.
        $this->notebook($teacher, $cur, $year, $d->toDateString(), 20);
        $this->notebook($teacher, $cur, $year, $d->toDateString(), 15);
        $this->notebook($teacher, $old, $prev, ($y - 1).'-05-10', 12);

        // Homework + lessons.
        $hw = Homework::create(['class_id' => $cur['class']->id, 'section_id' => $cur['section']->id, 'subject_id' => $cur['subject']->id, 'teacher_id' => $teacher->id,
            'title' => 'Chapter 3 sums', 'homework_date' => $d->toDateString(), 'submission_date' => $d->copy()->addDays(3)->toDateString(), 'academic_year_id' => $year->id]);
        Homework::create(['class_id' => $cur['class']->id, 'section_id' => $cur['section']->id, 'subject_id' => $cur['subject']->id, 'teacher_id' => $teacher->id,
            'title' => 'Chapter 4 sums', 'homework_date' => $d->toDateString(), 'submission_date' => $d->copy()->addDays(5)->toDateString(), 'academic_year_id' => $year->id]);
        $lesson = Lesson::create(['class_id' => $cur['class']->id, 'section_id' => $cur['section']->id, 'subject_id' => $cur['subject']->id, 'teacher_id' => $teacher->id,
            'title' => 'Fractions', 'lesson_date' => $d->toDateString(), 'academic_year_id' => $year->id]);
        LessonTopic::create(['lesson_id' => $lesson->id, 'title' => 'Halves', 'is_complete' => true, 'position' => 1]);
        LessonTopic::create(['lesson_id' => $lesson->id, 'title' => 'Quarters', 'is_complete' => false, 'position' => 2]);

        // Pay: two paid payslips this session (one with an advance held back and an extra-duty line), one still generated, one last session.
        $jan = $this->payslip($teacher, $year, $y.'-01', ['basic_salary' => 8000, 'gross_earnings' => 10500, 'total_deductions' => 500, 'net_pay' => 10000, 'advance_deduction' => 1000]);
        PayslipItem::create(['payslip_id' => $jan->id, 'name' => 'Proxy class × 1', 'type' => 'earning', 'amount' => 500, 'extra_kind' => 'proxy_class']);
        $this->paid($jan, $y.'-01-31', 'bank');
        $feb = $this->payslip($teacher, $year, $y.'-02', ['gross_earnings' => 10000, 'total_deductions' => 500, 'net_pay' => 9500]);
        $this->paid($feb, $y.'-02-28');
        $mar = $this->payslip($teacher, $year, $y.'-03', ['gross_earnings' => 9000, 'total_deductions' => 0, 'net_pay' => 9000]);
        $old1 = $this->payslip($teacher, $prev, ($y - 1).'-12', ['basic_salary' => 7000, 'gross_earnings' => 8000, 'total_deductions' => 0, 'net_pay' => 8000]);
        $this->paid($old1, ($y - 1).'-12-30');

        // Extra-duty pay: one rode on the January payslip (paid with it), one paid on its own, one waiting, one cancelled.
        $inSlip = $this->extra($teacher, ['pay_date' => $y.'-01-12', 'kind' => 'proxy_class', 'amount' => 500, 'rate' => 500, 'status' => 'paid', 'payslip_id' => $jan->id, 'paid_on' => $y.'-01-31', 'method' => 'bank']);
        $own = $this->extra($teacher, ['pay_date' => $y.'-02-10', 'kind' => 'exam_duty', 'amount' => 700, 'rate' => 700, 'status' => 'paid', 'paid_on' => $y.'-02-11', 'method' => 'cash']);
        $waiting = $this->extra($teacher, ['pay_date' => $d->toDateString(), 'kind' => 'notebook_check', 'amount' => 300, 'rate' => 300, 'status' => 'pending']);
        $cancelled = $this->extra($teacher, ['pay_date' => $y.'-03-01', 'kind' => 'overtime', 'amount' => 400, 'rate' => 400, 'status' => 'cancelled']);

        // Advances: 3000 approved with 1000 recovered, a pending request, a rejected one.
        $adv = $this->advance($teacher, 3000, ['recovered_amount' => 1000, 'requested_at' => $y.'-01-05']);
        $this->advance($teacher, 500, ['status' => 'pending', 'requested_at' => $y.'-04-01']);
        $this->advance($teacher, 200, ['status' => 'rejected', 'requested_at' => $y.'-04-02']);

        // Exam duty: attended / absent / assigned.
        $exam = Exam::create(['name' => 'Half-yearly', 'is_active' => true, 'academic_year_id' => $year->id]);
        $dutyA = $this->duty($teacher, $year, $y.'-02-10', 'attended', $exam, $cur['room']);
        $this->duty($teacher, $year, $y.'-02-11', 'absent', $exam, $cur['room']);
        $this->duty($teacher, $year, $y.'-02-12', 'assigned', $exam, $cur['room']);
        // The pay raised from the attended duty (the one paid on its own).
        $own->update(['source_type' => (new ExamDuty)->getMorphClass(), 'source_id' => $dutyA->id]);

        // Attendance, leave, evaluation, documents.
        foreach ([['01', 'P'], ['02', 'P'], ['03', 'L'], ['04', 'A'], ['05', 'H']] as [$day, $st]) {
            StaffAttendance::create(['staff_id' => $teacher->id, 'date' => $y.'-02-'.$day, 'status' => $st]);
        }
        StaffAttendance::create(['staff_id' => $teacher->id, 'date' => ($y - 1).'-03-01', 'status' => 'P']);

        $type = LeaveType::create(['name' => 'Casual', 'days_allowed' => 10, 'is_active' => true, 'academic_year_id' => $year->id]);
        LeaveApplication::create(['staff_id' => $teacher->id, 'leave_type_id' => $type->id, 'from_date' => $y.'-03-02', 'to_date' => $y.'-03-04', 'days' => 3, 'reason' => 'Family', 'status' => 'approved', 'academic_year_id' => $year->id]);
        LeaveApplication::create(['staff_id' => $teacher->id, 'leave_type_id' => $type->id, 'from_date' => $y.'-05-02', 'to_date' => $y.'-05-03', 'days' => 2, 'reason' => 'Trip', 'status' => 'pending', 'academic_year_id' => $year->id]);

        TeacherEvaluation::create(['staff_id' => $teacher->id, 'term' => 'T1', 'evaluation_date' => $y.'-03-10', 'criteria' => [['name' => 'Punctuality', 'score' => 8]], 'total_score' => 8, 'academic_year_id' => $year->id]);

        $template = CertificateTemplate::create(['name' => 'Experience Letter', 'holder_type' => 'staff', 'heading' => 'Experience', 'body' => 'x', 'is_active' => true]);
        $log = DocumentGenerationLog::create(['document_type' => 'certificate', 'template_id' => $template->id, 'holder_type' => 'staff', 'holder_ids' => [$teacher->id], 'holder_count' => 1, 'generated_at' => now()]);
        DocumentSerial::create(['serial_no' => 'CERT-'.$y.'-000001', 'serial_year' => $y, 'serial_seq' => 1, 'generation_log_id' => $log->id, 'certificate_template_id' => $template->id, 'holder_type' => 'staff', 'holder_id' => $teacher->id]);

        return compact('teacher', 'other', 'year', 'prev', 'cur', 'old', 'jan', 'feb', 'mar', 'old1', 'inSlip', 'own', 'waiting', 'cancelled', 'adv', 'exam', 'hw', 'y');
    }
}
