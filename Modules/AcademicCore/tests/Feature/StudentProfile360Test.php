<?php

namespace Modules\AcademicCore\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentPromotion;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\AcademicCore\Services\StudentProfile\ProfileTabs;
use Modules\AcademicCore\Services\StudentProfile\TableGuard;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;
use Modules\Dormitory\Models\Dormitory;
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\RoomType;
use Modules\Dormitory\Models\StudentDormitory;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamResult;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Services\FeeService;
use Modules\Foundation\Models\AcademicYear;
use Modules\HumanResource\Models\Staff;
use Modules\HumanResource\Services\StaffService;
use Modules\Homework\Models\Homework;
use Modules\Homework\Models\HomeworkStudent;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\StudentLeaveApplication;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookIssue;
use Modules\Library\Models\LibraryMember;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Transport\Models\StudentTransport;
use Modules\Transport\Models\TransportRoute;
use Modules\Transport\Models\Vehicle;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Models\WalletTransaction;
use Tests\TestCase;

/**
 * The 360-degree student profile (academic.students.show): tabs, the academic-year switcher,
 * all-time attendance, all-years fees, the student's own routine, and the permission rules.
 *
 * Every fixture is built through the real models/services in the test itself — two academic
 * years, a different class + section in each, and data hanging off both — because the whole
 * point of the page is to read across them without the active-year scope getting in the way.
 */
class StudentProfile360Test extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $now;

    private AcademicYear $prev;

    private SchoolClass $classNow;

    private SchoolClass $classPrev;

    private Section $secNow;

    private Section $secPrev;

    private Student $student;

    private int $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        TableGuard::flush();
        $this->actingAsRole('super-admin');
        $this->world();
    }

    // ------------------------------------------------------------------ fixtures

    /** The running session, a previous one, a class + section in each and one student enrolled in both. */
    private function world(): void
    {
        $this->year = (int) date('Y');
        $this->now = AcademicYear::where('is_active', true)->firstOrFail();
        $this->prev = AcademicYear::create([
            'title' => 'Previous Session', 'year' => $this->year - 1,
            'start_date' => ($this->year - 1).'-01-01', 'end_date' => ($this->year - 1).'-12-31', 'is_active' => false,
        ]);

        $this->classNow = SchoolClass::create(['name' => 'Class Six', 'is_active' => true, 'academic_year_id' => $this->now->id]);
        $this->secNow = Section::create(['name' => 'Sec B', 'is_active' => true, 'academic_year_id' => $this->now->id]);
        $this->classPrev = SchoolClass::create(['name' => 'Class Five', 'is_active' => true, 'academic_year_id' => $this->prev->id]);
        $this->secPrev = Section::create(['name' => 'Sec A', 'is_active' => true, 'academic_year_id' => $this->prev->id]);

        $this->student = app(StudentAdmissionService::class)->admit([
            'first_name' => 'Ayesha', 'last_name' => 'Rahman', 'roll_no' => 12,
            'class_id' => $this->classNow->id, 'section_id' => $this->secNow->id,
        ]);

        StudentRecord::create([
            'student_id' => $this->student->id, 'class_id' => $this->classPrev->id, 'section_id' => $this->secPrev->id,
            'academic_year_id' => $this->prev->id, 'roll_no' => 7, 'is_promote' => true,
        ]);
    }

    /** Day-level attendance rows, one per status in the list, on consecutive days. */
    private function attend(AcademicYear $y, SchoolClass $c, Section $s, string $from, array $statuses, ?Student $student = null): void
    {
        $student ??= $this->student;
        $rows = [];
        foreach (array_values($statuses) as $i => $status) {
            $rows[] = [
                'student_id' => $student->id, 'class_id' => $c->id, 'section_id' => $s->id, 'subject_id' => null,
                'academic_year_id' => $y->id, 'date' => date('Y-m-d', strtotime($from.' +'.$i.' days')), 'status' => $status,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('student_attendances')->insert($chunk);
        }
    }

    private function fee(AcademicYear $y, SchoolClass $c, string $name, float $amount, float $paid = 0): FeeAssignment
    {
        $master = FeeMaster::create([
            'fee_group_id' => FeeGroup::create(['name' => 'Group '.$name, 'is_active' => true, 'academic_year_id' => $y->id])->id,
            'fee_type_id' => FeeType::create(['name' => $name, 'is_active' => true, 'academic_year_id' => $y->id])->id,
            'class_id' => $c->id, 'amount' => $amount, 'fine_type' => 'none', 'academic_year_id' => $y->id,
        ]);
        $a = FeeAssignment::create(['fee_master_id' => $master->id, 'student_id' => $this->student->id, 'academic_year_id' => $y->id, 'status' => 'unpaid']);

        if ($paid > 0) {
            $a->payments()->create([
                'receipt_no' => 'RCT-'.strtoupper(Str::random(8)), 'amount' => $paid, 'fine' => 0, 'discount' => 0,
                'paid_on' => date('Y-m-d'), 'method' => 'cash',
            ]);
        }

        return $a;
    }

    private function subject(AcademicYear $y, string $name): Subject
    {
        return Subject::create(['name' => $name, 'code' => strtoupper(substr($name, 0, 3)), 'is_active' => true, 'academic_year_id' => $y->id]);
    }

    private function period(AcademicYear $y, string $name, string $start, string $end, int $pos): ClassPeriod
    {
        return ClassPeriod::create(['name' => $name, 'start_time' => $start, 'end_time' => $end, 'position' => $pos, 'is_active' => true, 'academic_year_id' => $y->id]);
    }

    private function entry(AcademicYear $y, SchoolClass $c, Section $s, string $day, ClassPeriod $p, Subject $sub, ?Staff $teacher = null): TimetableEntry
    {
        return TimetableEntry::create([
            'class_id' => $c->id, 'section_id' => $s->id, 'day' => $day, 'class_period_id' => $p->id,
            'subject_id' => $sub->id, 'teacher_id' => $teacher?->id, 'academic_year_id' => $y->id,
        ]);
    }

    private function teacher(string $name, string $mobile): Staff
    {
        return app(StaffService::class)->create(['first_name' => $name, 'role' => 'teacher', 'mobile' => $mobile, 'is_active' => true]);
    }

    private function examResult(AcademicYear $y, SchoolClass $c, Section $s, string $examName, float $gpa, bool $pass = true): ExamResult
    {
        $exam = Exam::create(['name' => $examName, 'is_active' => true, 'academic_year_id' => $y->id]);

        return ExamResult::create([
            'exam_id' => $exam->id, 'student_id' => $this->student->id, 'class_id' => $c->id, 'section_id' => $s->id,
            'total_marks' => 400, 'total_full_mark' => 500, 'gpa' => $gpa, 'grade' => 'A', 'is_pass' => $pass, 'position' => 3,
            'academic_year_id' => $y->id,
        ]);
    }

    private function profile(array $query = []): \Illuminate\Testing\TestResponse
    {
        return $this->get(route('academic.students.show', ['student' => $this->student->id] + $query));
    }

    // ------------------------------------------------------------------- attendance

    public function test_all_time_attendance_totals_span_both_years_and_both_classes(): void
    {
        // last year, Class Five / Sec A: 6 present, 1 late, 2 absent, 1 holiday
        $this->attend($this->prev, $this->classPrev, $this->secPrev, ($this->year - 1).'-03-02', ['P', 'P', 'P', 'P', 'P', 'P', 'L', 'A', 'A', 'H']);
        // this year, Class Six / Sec B: 5 present, 3 absent, 1 half day
        $this->attend($this->now, $this->classNow, $this->secNow, $this->year.'-02-02', ['P', 'P', 'P', 'P', 'P', 'A', 'A', 'A', 'F']);

        $r = $this->profile(['tab' => 'attendance', 'year' => 'all'])->assertOk();

        $r->assertViewHas('d', function ($d) {
            $t = $d['totals'];

            return $t['P'] === 11 && $t['L'] === 1 && $t['A'] === 5 && $t['F'] === 1 && $t['H'] === 1 && $t['total'] === 19
                // (11 + 1 + 1) / (13 + 5) = 72.2% — the holiday is not a school day
                && $d['totalPercent'] === 72.2
                && $d['perYear']->count() === 2
                && $d['perYear']->pluck('class')->sort()->values()->all() === ['Class Five', 'Class Six']
                && $d['perYear']->pluck('section')->sort()->values()->all() === ['Sec A', 'Sec B'];
        });
        // both classes are named on the page although only one session is "active"
        $r->assertSee('Class Five')->assertSee('Class Six');
    }

    public function test_attendance_month_calendar_and_day_log_follow_the_chosen_session(): void
    {
        $this->attend($this->prev, $this->classPrev, $this->secPrev, ($this->year - 1).'-03-02', ['P', 'A', 'L']);
        $this->attend($this->now, $this->classNow, $this->secNow, $this->year.'-02-02', ['P', 'P', 'A', 'F']);

        $this->profile(['tab' => 'attendance', 'year' => $this->prev->id, 'cal' => ($this->year - 1).'-03'])->assertOk()
            ->assertViewHas('d', fn ($d) => $d['calendar']['month'] === ($this->year - 1).'-03'
                && $d['log']->total() === 3
                && $d['months']->count() === 1
                && $d['totals']['total'] === 7          // all-time totals ignore the picked session
                && $d['selected']['total'] === 3);

        // status filter + the "all years" log
        $this->profile(['tab' => 'attendance', 'year' => 'all', 'status' => 'A'])->assertOk()
            ->assertViewHas('d', fn ($d) => $d['log']->total() === 2);
    }

    public function test_subject_wise_attendance_rows_are_summarised_separately(): void
    {
        $maths = $this->subject($this->now, 'Algebraic Math');
        DB::table('student_attendances')->insert([
            'student_id' => $this->student->id, 'class_id' => $this->classNow->id, 'section_id' => $this->secNow->id, 'subject_id' => $maths->id,
            'academic_year_id' => $this->now->id, 'date' => $this->year.'-02-03', 'status' => 'A', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->profile(['tab' => 'attendance'])->assertOk()
            ->assertViewHas('d', fn ($d) => $d['totals']['total'] === 0 && $d['subjects']->count() === 1 && $d['subjects']->first()['subject'] === 'Algebraic Math');
    }

    // --------------------------------------------------------------------- fees

    public function test_fee_due_across_years_sums_and_equals_the_fee_service_balances(): void
    {
        $this->fee($this->prev, $this->classPrev, 'Tuition Old', 1000, 400);     // due 600
        $this->fee($this->now, $this->classNow, 'Tuition New', 2000, 500);       // due 1500
        $this->fee($this->now, $this->classNow, 'Exam Fee New', 300);           // due 300

        $r = $this->profile(['tab' => 'fees', 'year' => 'all'])->assertOk();

        $r->assertViewHas('d', function ($d) {
            $service = app(FeeService::class);
            $sum = $d['ledger']->getCollection()->sum(fn ($row) => $service->balance($row['assignment'])['due']);

            return $d['allTotals']['due'] === 2400.0
                && $d['allTotals']['billed'] === 3300.0
                && $d['allTotals']['paid'] === 900.0
                && $d['outstanding'] === 2400.0
                && round($sum, 2) === 2400.0
                && $d['ledger']->total() === 3
                && $d['perYear']->count() === 2
                && $d['payments']->total() === 2;
        });

        // the KPI card is the very same number
        $r->assertViewHas('kpis', fn ($k) => collect($k)->firstWhere('key', 'fee_due')['value'] === '2,400.00');
        // and the outstanding figure + a receipt link are on the page
        $r->assertSee('2,400.00');
    }

    public function test_outstanding_adds_pending_fines_but_the_fee_due_card_does_not(): void
    {
        $this->fee($this->now, $this->classNow, 'Tuition', 1000, 250);                                   // due 750
        \Modules\Fees\Models\StudentFine::create([
            'student_id' => $this->student->id, 'academic_year_id' => $this->now->id, 'reason' => 'Late to class',
            'amount' => 50, 'fine_date' => date('Y-m-d'), 'is_collected' => false,
        ]);

        $this->profile(['tab' => 'fees'])->assertOk()
            ->assertViewHas('d', fn ($d) => $d['allTotals']['due'] === 750.0 && $d['pendingFines'] === 50.0 && $d['outstanding'] === 800.0)
            ->assertViewHas('kpis', fn ($k) => collect($k)->firstWhere('key', 'fee_due')['value'] === '750.00');
    }

    // ------------------------------------------------------------------ routine

    private function routineWorld(): array
    {
        $teacher = $this->teacher('Karim', '01711000501');
        $p1 = $this->period($this->now, 'Period 1', '08:00', '08:45', 1);
        $p2 = $this->period($this->now, 'Period 2', '09:00', '09:45', 2);
        $maths = $this->subject($this->now, 'Algebraic Math');
        $english = $this->subject($this->now, 'Reading English');
        $zoology = $this->subject($this->now, 'Quantum Zoology');
        $otherSection = Section::create(['name' => 'Sec C', 'is_active' => true, 'academic_year_id' => $this->now->id]);

        $this->entry($this->now, $this->classNow, $this->secNow, 'saturday', $p1, $maths, $teacher);
        $this->entry($this->now, $this->classNow, $this->secNow, 'sunday', $p2, $english, $teacher);
        // someone else's timetable: another section of the same class
        $this->entry($this->now, $this->classNow, $otherSection, 'saturday', $p1, $zoology, $teacher);

        return compact('teacher', 'p1', 'p2', 'maths', 'english', 'zoology');
    }

    public function test_the_routine_tab_shows_only_the_students_class_and_section(): void
    {
        $this->routineWorld();

        $r = $this->profile(['tab' => 'routine'])->assertOk();

        $r->assertSee('Algebraic Math')->assertSee('Reading English')->assertSee('Karim')
            ->assertSee('08:00 – 08:45')                     // the period's start and end
            ->assertDontSee('Quantum Zoology');
        $r->assertViewHas('d', fn ($d) => count($d['cells']) === 2 && $d['subjects']->pluck('name')->sort()->values()->all() === ['Algebraic Math', 'Reading English']);
    }

    public function test_a_subject_of_another_student_group_is_left_out_of_the_routine(): void
    {
        $w = $this->routineWorld();
        $science = \Modules\AcademicCore\Models\StudentGroup::create(['name' => 'Science', 'is_active' => true, 'academic_year_id' => $this->now->id]);
        $arts = \Modules\AcademicCore\Models\StudentGroup::create(['name' => 'Arts', 'is_active' => true, 'academic_year_id' => $this->now->id]);
        $this->student->update(['student_group_id' => $arts->id]);

        // Maths is taught to the Science stream only; English to everybody.
        foreach ([[$w['maths'], $science->id, $w['teacher']], [$w['english'], null, $w['teacher']]] as [$subject, $group, $teacher]) {
            \Modules\AcademicCore\Models\SubjectAssignment::create([
                'class_id' => $this->classNow->id, 'section_id' => $this->secNow->id, 'subject_id' => $subject->id,
                'student_group_id' => $group, 'teacher_id' => $teacher->id, 'is_active' => true, 'academic_year_id' => $this->now->id,
            ]);
        }

        $this->profile(['tab' => 'routine'])->assertOk()
            ->assertSee('Reading English')->assertDontSee('Algebraic Math')
            ->assertViewHas('d', fn ($d) => $d['subjects']->count() === 1 && $d['hiddenCount'] === 1);
    }

    // -------------------------------------------------- the previous-year switcher

    public function test_switching_to_a_previous_year_shows_that_years_routine_fees_and_results_not_the_current_ones(): void
    {
        // --- this year
        $this->routineWorld();
        $this->fee($this->now, $this->classNow, 'Tuition New', 2000, 500);
        $this->examResult($this->now, $this->classNow, $this->secNow, 'Final Current Exam', 4.5);

        // --- last year: another class, its own periods, subjects, teacher, fee and result
        $old = $this->teacher('Rahim', '01711000502');
        $op = $this->period($this->prev, 'Old Period', '10:30', '11:15', 1);
        $geo = $this->subject($this->prev, 'Prehistoric Geology');
        $this->entry($this->prev, $this->classPrev, $this->secPrev, 'monday', $op, $geo, $old);
        $this->fee($this->prev, $this->classPrev, 'Tuition Old', 1000, 400);
        $this->examResult($this->prev, $this->classPrev, $this->secPrev, 'Final Prev Exam', 3.25, false);

        // routine
        $this->profile(['tab' => 'routine', 'year' => $this->prev->id])->assertOk()
            ->assertSee('Prehistoric Geology')->assertSee('Rahim')->assertSee('10:30 – 11:15')->assertSee('Class Five')
            ->assertSee('Previous Session')->assertSee(__('p5.back_to_current'))
            ->assertDontSee('Algebraic Math')->assertDontSee('Karim');
        $this->profile(['tab' => 'routine'])->assertOk()
            ->assertSee('Algebraic Math')->assertDontSee('Prehistoric Geology')->assertDontSee(__('p5.back_to_current'));

        // fees: that year's ledger only, but the all-years outstanding figure stays
        $this->profile(['tab' => 'fees', 'year' => $this->prev->id])->assertOk()
            ->assertViewHas('d', fn ($d) => $d['ledger']->total() === 1
                && $d['ledger']->first()['balance']['due'] === 600.0
                && $d['scopeTotals']['billed'] === 1000.0
                && $d['allTotals']['due'] === 2100.0)
            ->assertSee('Tuition Old')->assertDontSee('Tuition New');

        // results: the table lists that year's exam only. (The header's "latest exam" card is all-time,
        // so the other year's exam may still be named up there - the rows are what must not mix.)
        $this->profile(['tab' => 'exams', 'year' => $this->prev->id])->assertOk()
            ->assertSee('Final Prev Exam')
            ->assertViewHas('d', fn ($d) => $d['results']->total() === 1 && ! $d['results']->first()->is_pass
                && array_values($d['examNames']) === ['Final Prev Exam']
                && $d['selectedName'] === 'Final Prev Exam'
                && (int) $d['summary']->n === 1);
        $this->profile(['tab' => 'exams'])->assertOk()
            ->assertSee('Final Current Exam')
            ->assertViewHas('d', fn ($d) => $d['results']->total() === 1 && $d['results']->first()->is_pass
                && array_values($d['examNames']) === ['Final Current Exam']
                && $d['selectedName'] === 'Final Current Exam')
            ->assertViewHas('kpis', fn ($k) => str_contains(collect($k)->firstWhere('key', 'exam')['sub'], 'Final Current Exam'));

        // the all-time numbers in the header do not move with the picked session
        $this->attend($this->prev, $this->classPrev, $this->secPrev, ($this->year - 1).'-03-02', ['P', 'A']);
        $this->profile(['tab' => 'routine', 'year' => $this->prev->id])
            ->assertViewHas('kpis', fn ($k) => collect($k)->firstWhere('key', 'att_all')['value'] === '50%'
                && collect($k)->firstWhere('key', 'fee_due')['value'] === '2,100.00');
    }

    public function test_the_year_switcher_defaults_to_the_running_year_and_all_years_only_where_it_makes_sense(): void
    {
        $this->profile(['tab' => 'attendance'])->assertOk()
            ->assertViewHas('ctx', fn ($c) => $c->yearId === $this->now->id && ! $c->isAllYears());
        $this->profile(['tab' => 'attendance', 'year' => 'all'])->assertOk()
            ->assertViewHas('ctx', fn ($c) => $c->isAllYears());
        // the routine is one session's timetable: "all" falls back to the running year, with a note
        $this->profile(['tab' => 'routine', 'year' => 'all'])->assertOk()
            ->assertViewHas('ctx', fn ($c) => $c->yearId === $this->now->id && $c->allUnsupported);
        // a made-up year is ignored
        $this->profile(['tab' => 'fees', 'year' => 999999])->assertOk()
            ->assertViewHas('ctx', fn ($c) => $c->yearId === $this->now->id);
        // a student with no enrolment in the running year opens on the newest year they have
        $ghost = app(StudentAdmissionService::class)->admit(['first_name' => 'Ghost', 'class_id' => $this->classNow->id, 'section_id' => $this->secNow->id]);
        StudentRecord::allYears()->where('student_id', $ghost->id)->update(['academic_year_id' => $this->prev->id, 'class_id' => $this->classPrev->id, 'section_id' => $this->secPrev->id]);
        $this->get(route('academic.students.show', ['student' => $ghost->id]))->assertOk()
            ->assertViewHas('ctx', fn ($c) => $c->yearId === $this->prev->id);
    }

    // ------------------------------------------------------------- permissions

    private function viewerWith(array $permissions): User
    {
        $user = User::create(['name' => 'Limited Viewer', 'username' => 'limited-'.Str::random(5), 'password' => bcrypt('password'), 'is_active' => true]);
        $user->givePermissionTo($permissions);
        $this->actingAs($user);

        return $user;
    }

    public function test_a_viewer_without_fees_view_has_no_fees_tab_and_gets_403_forcing_it(): void
    {
        $this->fee($this->now, $this->classNow, 'Tuition New', 2000);
        $this->viewerWith(['students.view']);

        $this->profile()->assertOk()
            ->assertViewHas('ctx', fn ($c) => ! in_array('fees', $c->visibleTabs, true) && ! in_array('attendance', $c->visibleTabs, true))
            ->assertViewHas('kpis', fn ($k) => collect($k)->pluck('key')->intersect(['fee_due', 'att_all', 'wallet'])->isEmpty())
            ->assertDontSee('Tuition New');

        $this->profile(['tab' => 'fees'])->assertForbidden();
        $this->profile(['tab' => 'attendance'])->assertForbidden();
        $this->profile(['tab' => 'wallet'])->assertForbidden();
        // what they may open still works
        $this->profile(['tab' => 'history'])->assertOk();
        $this->profile(['tab' => 'documents'])->assertOk();
    }

    public function test_the_fees_tab_appears_for_a_viewer_who_holds_fees_view_and_collect_follows_fees_collect(): void
    {
        $this->fee($this->now, $this->classNow, 'Tuition New', 2000);

        $this->viewerWith(['students.view', 'fees.view']);
        $this->profile(['tab' => 'fees'])->assertOk()->assertSee('Tuition New')
            ->assertDontSee(route('fees.collect.index', ['student_id' => $this->student->id]), false);

        $this->viewerWith(['students.view', 'fees.view', 'fees.collect']);
        $this->profile(['tab' => 'fees'])->assertOk()
            ->assertSee(route('fees.collect.index', ['student_id' => $this->student->id]), false);
    }

    public function test_a_user_without_students_view_cannot_open_the_profile(): void
    {
        $this->viewerWith(['fees.view']);
        $this->profile()->assertForbidden();
    }

    // ---------------------------------------------------------------- rendering

    /** Real rows in every module the profile reads, so each tab renders more than its empty state. */
    private function everything(): void
    {
        $this->attend($this->prev, $this->classPrev, $this->secPrev, ($this->year - 1).'-03-02', ['P', 'A', 'L', 'H']);
        $this->attend($this->now, $this->classNow, $this->secNow, $this->year.'-02-02', ['P', 'P', 'A']);
        $this->fee($this->prev, $this->classPrev, 'Tuition Old', 1000, 400);
        $this->fee($this->now, $this->classNow, 'Tuition New', 2000, 500);
        $this->examResult($this->now, $this->classNow, $this->secNow, 'Final Current Exam', 4.5);
        $this->routineWorld();

        $maths = $this->subject($this->now, 'Homework Subject');
        $hw = Homework::create([
            'class_id' => $this->classNow->id, 'section_id' => $this->secNow->id, 'subject_id' => $maths->id,
            'title' => 'Chapter 4 exercises', 'homework_date' => date('Y-m-d', strtotime('-3 days')), 'submission_date' => date('Y-m-d', strtotime('+3 days')),
            'evaluation_marks' => 10, 'academic_year_id' => $this->now->id,
        ]);
        Homework::create([
            'class_id' => $this->classNow->id, 'section_id' => $this->secNow->id, 'subject_id' => $maths->id,
            'title' => 'Overdue worksheet', 'homework_date' => date('Y-m-d', strtotime('-9 days')), 'submission_date' => date('Y-m-d', strtotime('-2 days')),
            'academic_year_id' => $this->now->id,
        ]);
        HomeworkStudent::create(['homework_id' => $hw->id, 'student_id' => $this->student->id, 'is_complete' => true, 'obtained_marks' => 8, 'comment' => 'Neat work', 'evaluated_on' => date('Y-m-d')]);

        if (Schema::hasTable('notebook_checks') && Schema::hasTable('notebook_check_students')) {
            $id = DB::table('notebook_checks')->insertGetId([
                'check_date' => date('Y-m-d'), 'class_id' => $this->classNow->id, 'section_id' => $this->secNow->id, 'subject_id' => $maths->id,
                'kind' => 'classwork', 'total_students' => 30, 'checked_count' => 30, 'remarks' => 'Weekly check',
                'academic_year_id' => $this->now->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('notebook_check_students')->insert([
                'notebook_check_id' => $id, 'student_id' => $this->student->id, 'status' => 'incomplete', 'remark' => 'Missing two pages',
                'marks' => 6, 'grade' => 'B', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $type = BehaviourType::create(['title' => 'Helped a classmate', 'point' => 5, 'is_active' => true]);
        BehaviourRecord::create(['student_id' => $this->student->id, 'behaviour_type_id' => $type->id, 'incident_date' => date('Y-m-d'), 'comment' => 'Kind', 'points' => 5, 'academic_year_id' => $this->now->id]);

        $leave = LeaveType::create(['name' => 'Sick leave', 'days_allowed' => 5, 'is_active' => true, 'academic_year_id' => $this->now->id]);
        StudentLeaveApplication::create([
            'student_id' => $this->student->id, 'leave_type_id' => $leave->id, 'from_date' => date('Y-m-d'), 'to_date' => date('Y-m-d', strtotime('+1 day')),
            'days' => 2, 'reason' => 'Fever', 'status' => 'approved', 'academic_year_id' => $this->now->id,
        ]);

        $route = TransportRoute::create(['name' => 'Route Alpha', 'fare' => 500, 'start_point' => 'Mirpur', 'end_point' => 'School', 'is_active' => true]);
        $bus = Vehicle::create(['vehicle_no' => 'DHK-1234', 'driver_name' => 'Jabbar', 'driver_phone' => '01711000999', 'is_active' => true]);
        StudentTransport::create(['student_id' => $this->student->id, 'transport_route_id' => $route->id, 'vehicle_id' => $bus->id, 'academic_year_id' => $this->now->id]);

        $hall = Dormitory::create(['name' => 'North Hall', 'type' => 'boys', 'is_active' => true]);
        $roomType = RoomType::create(['name' => 'Double', 'is_active' => true]);
        $room = DormitoryRoom::create(['dormitory_id' => $hall->id, 'room_type_id' => $roomType->id, 'room_no' => '101', 'capacity' => 2, 'cost' => 1200, 'is_active' => true]);
        StudentDormitory::create(['student_id' => $this->student->id, 'dormitory_room_id' => $room->id, 'academic_year_id' => $this->now->id]);

        $wallet = Wallet::create(['user_id' => $this->student->user_id, 'balance' => 150, 'is_active' => true]);
        WalletTransaction::create(['wallet_id' => $wallet->id, 'type' => 'credit', 'amount' => 150, 'balance_after' => 150, 'note' => 'Top up', 'transacted_on' => date('Y-m-d')]);

        $member = LibraryMember::create(['user_id' => $this->student->user_id, 'member_no' => 'LM-1', 'type' => 'student', 'joined_on' => date('Y-m-d'), 'is_active' => true]);
        $book = Book::create(['title' => 'The Great Book', 'quantity' => 2, 'available' => 1, 'is_active' => true]);
        BookIssue::create(['book_id' => $book->id, 'library_member_id' => $member->id, 'issue_date' => date('Y-m-d', strtotime('-20 days')), 'due_date' => date('Y-m-d', strtotime('-5 days')), 'is_returned' => false]);

        DocumentGenerationLog::create([
            'document_type' => DocumentGenerationLog::TYPE_ID_CARD, 'template_id' => 999, 'holder_type' => 'student',
            'holder_ids' => [$this->student->id], 'holder_count' => 1, 'generated_by' => auth()->id(), 'generated_at' => now(),
        ]);

        StudentPromotion::create([
            'student_id' => $this->student->id, 'previous_class_id' => $this->classPrev->id, 'current_class_id' => $this->classNow->id,
            'previous_section_id' => $this->secPrev->id, 'current_section_id' => $this->secNow->id,
            'previous_year_id' => $this->prev->id, 'current_year_id' => $this->now->id, 'previous_roll_no' => 7, 'current_roll_no' => 12,
            'result_status' => 'passed', 'academic_year_id' => $this->now->id,
        ]);
    }

    public function test_every_tab_renders_with_data_for_every_session_choice(): void
    {
        $this->everything();
        TableGuard::flush();

        foreach (array_keys(ProfileTabs::TABS) as $tab) {
            foreach ([[], ['year' => $this->prev->id], ['year' => 'all']] as $extra) {
                $this->profile(['tab' => $tab] + $extra)->assertOk()->assertSee($this->student->full_name);
            }
        }

        // a few tabs prove their rows are really there, not just their empty states
        $this->profile(['tab' => 'homework'])->assertSee('Chapter 4 exercises')->assertSee('Overdue worksheet')->assertSee('Neat work')
            ->assertViewHas('d', fn ($d) => (int) $d['counts']->assigned === 2 && (int) $d['counts']->marked === 1 && (int) $d['counts']->overdue === 1);
        $this->profile(['tab' => 'behaviour'])->assertSee('Helped a classmate');
        $this->profile(['tab' => 'leave'])->assertSee('Sick leave');
        $this->profile(['tab' => 'transport'])->assertSee('Route Alpha')->assertSee('DHK-1234');
        $this->profile(['tab' => 'dormitory'])->assertSee('North Hall');
        $this->profile(['tab' => 'wallet'])->assertSee('Top up')->assertSee('150.00');
        $this->profile(['tab' => 'library'])->assertSee('The Great Book');
        $this->profile(['tab' => 'documents'])->assertSee(__('p5.issued_documents'));
        $this->profile(['tab' => 'history'])->assertSee('Class Five')->assertSee('Class Six');

        if (Schema::hasTable('notebook_check_students')) {
            $this->profile(['tab' => 'homework'])->assertSee('Missing two pages')->assertSee(__('p5.nb_status_incomplete'));
        }
    }

    public function test_an_unknown_tab_opens_the_overview_and_the_extension_tabs_follow_their_views(): void
    {
        $this->profile(['tab' => 'no-such-tab'])->assertOk()->assertViewHas('tab', 'overview');

        // an extension tab is offered exactly while its partial exists
        $installed = ProfileTabs::installed();
        foreach (array_keys(ProfileTabs::EXTENSIONS) as $key) {
            $this->assertSame(
                view()->exists(ProfileTabs::EXTENSION_VIEW.$key),
                in_array($key, $installed, true),
                "extension tab {$key}",
            );
            $this->assertTrue(\Illuminate\Support\Facades\Lang::has('p5.tab_'.$key), "label for extension tab {$key}");
        }
    }

    public function test_every_extension_tab_that_has_a_partial_renders_inside_the_profile(): void
    {
        foreach (array_intersect(array_keys(ProfileTabs::EXTENSIONS), ProfileTabs::installed()) as $key) {
            $this->profile(['tab' => $key])->assertOk()
                ->assertViewHas('tab', $key)
                ->assertSee(__('p5.tab_'.$key));          // it is in the tab strip, and the page around it is intact
        }
        $this->assertTrue(true);   // no partial installed is fine: the tab simply is not offered
    }

    public function test_an_inactive_student_still_opens_with_the_notice(): void
    {
        $this->student->update(['is_active' => false]);

        $this->profile()->assertOk()->assertSee(__('a1.student_inactive_note'));
    }

    // --------------------------------------------------------------- performance

    /**
     * Queries the page itself runs: the sidebar the layout draws on every page of the app
     * (sidebar_* / licence lookups) is not the profile's doing and is left out of the count.
     *
     * @return array{0:int,1:list<string>}
     */
    private function overviewQueries(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->profile()->assertOk()->assertSee('Ayesha');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $own = array_values(array_filter(
            array_map(fn ($q) => Str::limit($q['query'], 150), $log),
            fn ($sql) => ! preg_match('/`(sidebar_[a-z_]+|qb_licenses)`/', $sql),
        ));

        return [count($own), $own];
    }

    public function test_the_overview_runs_a_bounded_number_of_queries_with_three_years_of_data(): void
    {
        $this->profile()->assertOk();                      // warm the permission cache like a second page view
        [$bare] = $this->overviewQueries();                // a student with an enrolment and nothing else

        $oldest = AcademicYear::create([
            'title' => 'Oldest Session', 'year' => $this->year - 2,
            'start_date' => ($this->year - 2).'-01-01', 'end_date' => ($this->year - 2).'-12-31', 'is_active' => false,
        ]);
        $classOld = SchoolClass::create(['name' => 'Class Four', 'is_active' => true, 'academic_year_id' => $oldest->id]);
        $secOld = Section::create(['name' => 'Sec D', 'is_active' => true, 'academic_year_id' => $oldest->id]);
        StudentRecord::create(['student_id' => $this->student->id, 'class_id' => $classOld->id, 'section_id' => $secOld->id, 'academic_year_id' => $oldest->id, 'roll_no' => 3, 'is_promote' => true]);

        // ~600 attendance rows: 200 school days in each of three sessions
        $pattern = array_merge(array_fill(0, 7, 'P'), ['A', 'L', 'P']);
        $days = array_slice(array_merge(...array_fill(0, 20, $pattern)), 0, 200);
        $this->attend($oldest, $classOld, $secOld, ($this->year - 2).'-01-05', $days);
        $this->attend($this->prev, $this->classPrev, $this->secPrev, ($this->year - 1).'-01-05', $days);
        $this->attend($this->now, $this->classNow, $this->secNow, $this->year.'-01-05', $days);
        $this->assertSame(600, DB::table('student_attendances')->where('student_id', $this->student->id)->count());

        // a dozen fees with payments, four a year
        foreach ([[$oldest, $classOld], [$this->prev, $this->classPrev], [$this->now, $this->classNow]] as [$y, $c]) {
            foreach (['Tuition', 'Exam', 'Library', 'Sports'] as $n => $name) {
                $this->fee($y, $c, $name.' '.$y->id, 500 + $n * 100, $n % 2 ? 100 : 0);
            }
        }
        $this->examResult($this->prev, $this->classPrev, $this->secPrev, 'Old Final', 3.5);
        $this->examResult($this->now, $this->classNow, $this->secNow, 'New Final', 4.0);
        $this->routineWorld();

        [$full, $sql] = $this->overviewQueries();

        // The whole request — auth, permission checks, header, KPI strip and the overview — in a
        // fixed handful of queries...
        $this->assertLessThan(40, $full, "the overview ran {$full} queries:
".implode("
", $sql));
        // ...and ~600 attendance rows, 12 fees and the results cost only the aggregate queries that
        // read them (one per kind of data), not a query per row.
        $this->assertLessThan(15, $full - $bare, "data added {$full} - {$bare} queries:
".implode("
", $sql));

        $this->profile(['tab' => 'attendance', 'year' => 'all'])->assertOk()
            ->assertViewHas('d', fn ($d) => $d['totals']['total'] === 600 && $d['perYear']->count() === 3);
    }

    // --------------------------------------------------------------------- lang

    public function test_p5_strings_exist_with_identical_keys_in_english_bengali_and_arabic(): void
    {
        $en = require base_path('lang/en/p5.php');
        $bn = require base_path('lang/bn/p5.php');
        $ar = require base_path('lang/ar/p5.php');

        $this->assertNotEmpty($en);
        $this->assertSame(array_keys($en), array_keys($bn));
        $this->assertSame(array_keys($en), array_keys($ar));

        foreach (['bn' => $bn, 'ar' => $ar] as $code => $lines) {
            foreach ($lines as $key => $text) {
                $this->assertNotSame('', trim($text), "{$code}.{$key} is empty");
                // placeholders must survive translation
                preg_match_all('/:[a-z_]+/', $en[$key], $want);
                foreach ($want[0] as $placeholder) {
                    $this->assertStringContainsString($placeholder, $text, "{$code}.{$key} lost {$placeholder}");
                }
            }
        }

        // a translated label is really different from English where the words differ
        $this->assertNotSame($en['tab_attendance'], $bn['tab_attendance']);
        $this->assertNotSame($en['tab_attendance'], $ar['tab_attendance']);
    }
}
