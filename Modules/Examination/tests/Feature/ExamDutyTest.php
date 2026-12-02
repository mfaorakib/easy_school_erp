<?php

namespace Modules\Examination\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Subject;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamDuty;
use Modules\Examination\Models\ExamSchedule;
use Modules\Examination\Models\ExamType;
use Modules\Examination\Services\ExamDutyService;
use Modules\Foundation\Models\AcademicYear;
use Modules\HumanResource\Models\Staff;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\Classroom;
use Modules\Timetable\Models\TimetableEntry;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * The exam duty roster: who invigilates which room. A teacher already on a duty (or teaching a class) at that
 * time is refused; the board saves a whole day at once; attending is recorded; the log has the Active | Trash
 * lifecycle; the roster and slip print.
 */
class ExamDutyTest extends TestCase
{
    use RefreshDatabase;

    private Exam $exam;

    private Classroom $room1;

    private Classroom $room2;

    private Staff $ann;

    private Staff $bob;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $type = ExamType::create(['name' => 'Term', 'is_active' => true]);
        $this->exam = Exam::create(['name' => 'Mid Term', 'exam_type_id' => $type->id, 'is_active' => true]);
        $this->room1 = Classroom::create(['room_no' => 'R-101', 'capacity' => 30, 'is_active' => true]);
        $this->room2 = Classroom::create(['room_no' => 'R-102', 'capacity' => 30, 'is_active' => true]);
        $this->ann = $this->staff('Ann');
        $this->bob = $this->staff('Bob');
    }

    private function staff(string $name): Staff
    {
        $user = User::create(['name' => $name, 'username' => strtolower($name).(++$this->seq), 'password' => bcrypt('x'), 'is_active' => true]);

        return Staff::create(['user_id' => $user->id, 'first_name' => $name, 'full_name' => $name, 'staff_no' => 'S'.$this->seq, 'is_active' => true]);
    }

    private function duty(array $over = []): ExamDuty
    {
        return ExamDuty::create($over + [
            'exam_id' => $this->exam->id, 'duty_date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '12:00',
            'classroom_id' => $this->room1->id, 'teacher_id' => $this->ann->id, 'role' => 'invigilator', 'status' => 'assigned',
        ]);
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'exam_id' => $this->exam->id, 'duty_date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '12:00',
            'classroom_id' => $this->room1->id, 'teacher_id' => $this->ann->id, 'role' => 'invigilator',
        ];
    }

    /** A user holding only the given permissions. */
    private function actingWith(array $permissions): void
    {
        $user = User::create(['name' => 'Clerk', 'username' => 'clerk'.(++$this->seq), 'password' => bcrypt('x'), 'is_active' => true]);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user);
    }

    // ------------------------------------------------------------------ clashes

    public function test_a_teacher_cannot_be_on_two_overlapping_duties(): void
    {
        $this->duty();

        $this->post(route('exam.duties.store'), $this->payload(['classroom_id' => $this->room2->id, 'start_time' => '11:00', 'end_time' => '13:00']))
            ->assertSessionHasErrors('teacher_id');

        $this->assertSame(1, ExamDuty::count());
    }

    public function test_back_to_back_and_other_day_duties_are_fine(): void
    {
        $this->duty();

        $this->post(route('exam.duties.store'), $this->payload(['classroom_id' => $this->room2->id, 'start_time' => '12:00', 'end_time' => '14:00']))
            ->assertSessionHasNoErrors();
        $this->post(route('exam.duties.store'), $this->payload(['duty_date' => '2026-12-15']))->assertSessionHasNoErrors();

        $this->assertSame(3, ExamDuty::count());
    }

    public function test_a_cancelled_duty_does_not_block_the_teacher(): void
    {
        $this->duty(['status' => 'cancelled']);

        $this->post(route('exam.duties.store'), $this->payload(['classroom_id' => $this->room2->id]))->assertSessionHasNoErrors();

        $this->assertSame(2, ExamDuty::count());
    }

    public function test_a_teacher_teaching_a_class_at_that_time_is_refused(): void
    {
        $class = $this->classAndSection();
        $subject = Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
        $period = ClassPeriod::create(['name' => 'P2', 'start_time' => '10:00', 'end_time' => '10:45', 'position' => 2, 'is_active' => true]);
        // 2026-12-14 is a Monday.
        TimetableEntry::create($class + ['day' => 'monday', 'class_period_id' => $period->id, 'subject_id' => $subject->id, 'teacher_id' => $this->ann->id]);

        $this->post(route('exam.duties.store'), $this->payload())->assertSessionHasErrors('teacher_id');
        $this->assertSame(0, ExamDuty::count());

        // The same teacher is free on a day the timetable does not have them teaching (Tuesday).
        $this->post(route('exam.duties.store'), $this->payload(['duty_date' => '2026-12-15']))->assertSessionHasNoErrors();
        $this->assertSame(1, ExamDuty::count());
    }

    public function test_the_end_time_must_be_after_the_start_time(): void
    {
        $this->post(route('exam.duties.store'), $this->payload(['start_time' => '12:00', 'end_time' => '09:00']))->assertSessionHasErrors('end_time');
    }

    public function test_editing_a_duty_onto_a_busy_slot_is_refused(): void
    {
        $this->duty();
        $other = $this->duty(['classroom_id' => $this->room2->id, 'start_time' => '13:00', 'end_time' => '15:00']);

        $this->put(route('exam.duties.update', $other), $this->payload(['classroom_id' => $this->room2->id, 'start_time' => '11:00', 'end_time' => '14:00']))
            ->assertSessionHasErrors('teacher_id');

        // Its own old slot never counts against itself.
        $this->put(route('exam.duties.update', $other), $this->payload(['classroom_id' => $this->room2->id, 'start_time' => '13:00', 'end_time' => '16:00']))
            ->assertSessionHasNoErrors();
    }

    public function test_busy_map_flags_everyone_busy_at_a_time(): void
    {
        $this->duty();

        $busy = app(ExamDutyService::class)->busyMap('2026-12-14', '10:00', '11:00');

        $this->assertArrayHasKey($this->ann->id, $busy);
        $this->assertArrayNotHasKey($this->bob->id, $busy);
        $this->assertSame([], app(ExamDutyService::class)->busyMap('2026-12-14', '12:00', '13:00'));
    }

    // -------------------------------------------------------------------- board

    public function test_the_board_saves_a_whole_day_in_one_go(): void
    {
        $this->post(route('exam.duties.board.store'), [
            'exam_id' => $this->exam->id, 'duty_date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '12:00', 'shift' => 'Morning',
            'rows' => [
                ['classroom_id' => $this->room1->id, 'teacher_id' => $this->ann->id, 'role' => 'chief_invigilator', 'notes' => ''],
                ['classroom_id' => $this->room2->id, 'teacher_id' => $this->bob->id, 'role' => 'invigilator', 'notes' => ''],
                ['classroom_id' => '', 'teacher_id' => '', 'role' => 'hall_supervisor', 'notes' => ''],   // empty row is ignored
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(2, ExamDuty::count());
        $this->assertSame('chief_invigilator', ExamDuty::where('teacher_id', $this->ann->id)->value('role'));
        $this->assertSame('Morning', ExamDuty::first()->shift);
    }

    public function test_the_board_is_all_or_nothing_when_someone_is_busy(): void
    {
        $this->duty(['teacher_id' => $this->bob->id, 'classroom_id' => $this->room2->id]);

        $this->post(route('exam.duties.board.store'), [
            'exam_id' => $this->exam->id, 'duty_date' => '2026-12-14', 'start_time' => '10:00', 'end_time' => '11:00',
            'rows' => [
                ['classroom_id' => $this->room1->id, 'teacher_id' => $this->ann->id, 'role' => 'invigilator'],
                ['classroom_id' => $this->room2->id, 'teacher_id' => $this->bob->id, 'role' => 'invigilator'],
            ],
        ])->assertSessionHasErrors('rows.1.teacher_id');

        $this->assertSame(1, ExamDuty::count());   // Ann was not saved either
    }

    public function test_the_board_refuses_one_teacher_in_two_rooms(): void
    {
        $this->post(route('exam.duties.board.store'), [
            'exam_id' => $this->exam->id, 'duty_date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '12:00',
            'rows' => [
                ['classroom_id' => $this->room1->id, 'teacher_id' => $this->ann->id, 'role' => 'invigilator'],
                ['classroom_id' => $this->room2->id, 'teacher_id' => $this->ann->id, 'role' => 'invigilator'],
            ],
        ])->assertSessionHasErrors('rows.1.teacher_id');

        $this->assertSame(0, ExamDuty::count());
    }

    public function test_the_board_needs_at_least_one_teacher(): void
    {
        $this->post(route('exam.duties.board.store'), [
            'exam_id' => $this->exam->id, 'duty_date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '12:00',
            'rows' => [['classroom_id' => $this->room1->id, 'teacher_id' => '', 'role' => 'invigilator']],
        ])->assertSessionHasErrors('rows');
    }

    public function test_the_board_page_defaults_the_times_from_the_exam_schedule_and_flags_busy_teachers(): void
    {
        $class = $this->classAndSection();
        $subject = Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
        ExamSchedule::create($class + [
            'exam_id' => $this->exam->id, 'subject_id' => $subject->id, 'exam_date' => '2026-12-14',
            'start_time' => '09:00', 'end_time' => '12:00', 'full_mark' => 100, 'pass_mark' => 33,
        ]);
        $this->duty(['teacher_id' => $this->bob->id, 'classroom_id' => $this->room2->id]);

        $this->get(route('exam.duties.board', ['exam_id' => $this->exam->id]))
            ->assertOk()
            ->assertViewHas('date', '2026-12-14')
            ->assertViewHas('start', '09:00')
            ->assertViewHas('end', '12:00')
            ->assertViewHas('busyCount', 1)
            ->assertViewHas('teacherOptions', fn ($o) => str_contains($o[$this->bob->id], __('p8.busy_flag')) && ! str_contains($o[$this->ann->id], __('p8.busy_flag')))
            ->assertSee('R-101')->assertSee('R-102');
    }

    // --------------------------------------------------------------- attendance

    public function test_marking_attended_and_absent(): void
    {
        $duty = $this->duty();

        $this->post(route('exam.duties.mark', $duty), ['status' => 'attended'])->assertSessionHasNoErrors();
        $duty->refresh();
        $this->assertSame('attended', $duty->status);
        $this->assertNotNull($duty->attended_at);

        $this->post(route('exam.duties.mark', $duty), ['status' => 'absent']);
        $duty->refresh();
        $this->assertSame('absent', $duty->status);
        $this->assertNull($duty->attended_at);

        $this->post(route('exam.duties.mark', $duty), ['status' => 'nonsense'])->assertSessionHasErrors('status');
    }

    public function test_bulk_marking_attended(): void
    {
        $a = $this->duty();
        $b = $this->duty(['teacher_id' => $this->bob->id, 'classroom_id' => $this->room2->id]);

        $this->post(route('exam.duties.bulkMark'), ['ids' => [$a->id, $b->id], 'status' => 'attended'])->assertSessionHasNoErrors();

        $this->assertSame(2, ExamDuty::where('status', 'attended')->count());
    }

    public function test_an_absent_duty_cannot_be_revived_onto_a_busy_slot(): void
    {
        $absent = $this->duty(['status' => 'absent']);
        $this->duty(['classroom_id' => $this->room2->id]);   // Ann is now busy with another duty at the same time

        $this->post(route('exam.duties.mark', $absent), ['status' => 'attended'])->assertSessionHasErrors('status');
        $this->assertSame('absent', $absent->fresh()->status);
    }

    public function test_who_and_role_are_locked_once_attended(): void
    {
        $duty = $this->duty(['status' => 'attended']);

        $this->put(route('exam.duties.update', $duty), $this->payload(['teacher_id' => $this->bob->id]))->assertSessionHasErrors('teacher_id');
        $this->assertSame($this->ann->id, $duty->fresh()->teacher_id);

        // Everything else can still be corrected.
        $this->put(route('exam.duties.update', $duty), ['exam_id' => $this->exam->id, 'duty_date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '12:30', 'notes' => 'late finish'])
            ->assertSessionHasNoErrors();
        $this->assertSame('late finish', $duty->fresh()->notes);
    }

    // ------------------------------------------------------------ trash + lists

    public function test_trash_lifecycle_and_bulk(): void
    {
        $a = $this->duty();
        $b = $this->duty(['teacher_id' => $this->bob->id, 'classroom_id' => $this->room2->id]);

        $this->delete(route('exam.duties.destroy', $a))->assertRedirect();
        $this->assertSoftDeleted($a);

        $ids = fn ($p) => $p->getCollection()->pluck('id')->map(fn ($i) => (int) $i)->all();
        $this->get(route('exam.duties.index'))->assertOk()
            ->assertViewHas('duties', fn ($p) => $ids($p) === [$b->id]);
        $this->get(route('exam.duties.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('duties', fn ($p) => $ids($p) === [$a->id]);

        $this->post(route('exam.duties.restore', $a->id))->assertRedirect();
        $this->assertNotSoftDeleted($a);

        // A live duty cannot be force-deleted; a trashed one can.
        $this->delete(route('exam.duties.force', $a->id))->assertSessionHas('error');
        $this->assertNotNull(ExamDuty::find($a->id));
        $this->post(route('exam.duties.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
        $this->assertSame(0, ExamDuty::count());
        $this->post(route('exam.duties.bulk'), ['action' => 'restore', 'ids' => [$a->id]]);
        $this->assertSame(1, ExamDuty::count());
        $this->delete(route('exam.duties.force', $b->id))->assertSessionHas('status');
        $this->assertNull(ExamDuty::withTrashed()->find($b->id));
    }

    public function test_the_log_filters_search_and_numbers_its_rows(): void
    {
        $this->duty();
        $this->duty(['teacher_id' => $this->bob->id, 'classroom_id' => $this->room2->id, 'duty_date' => '2026-12-15', 'status' => 'attended', 'role' => 'chief_invigilator']);

        $names = fn ($p) => $p->getCollection()->pluck('teacher.full_name')->sort()->values()->all();

        $this->get(route('exam.duties.index', ['teacher_id' => $this->ann->id]))->assertViewHas('duties', fn ($p) => $names($p) === ['Ann']);
        $this->get(route('exam.duties.index', ['status' => 'attended']))->assertViewHas('duties', fn ($p) => $names($p) === ['Bob']);
        $this->get(route('exam.duties.index', ['role' => 'chief_invigilator']))->assertViewHas('duties', fn ($p) => $names($p) === ['Bob']);
        $this->get(route('exam.duties.index', ['classroom_id' => $this->room1->id]))->assertViewHas('duties', fn ($p) => $names($p) === ['Ann']);
        $this->get(route('exam.duties.index', ['date' => '2026-12-15']))->assertViewHas('duties', fn ($p) => $names($p) === ['Bob']);
        $this->get(route('exam.duties.index', ['q' => 'bob']))->assertViewHas('duties', fn ($p) => $names($p) === ['Bob']);
        $this->get(route('exam.duties.index'))->assertOk()->assertViewHas('duties', fn ($p) => $p->total() === 2)->assertSee(__('kit.sl'));
    }

    public function test_every_duty_page_renders(): void
    {
        $duty = $this->duty();

        foreach ([
            route('exam.duties.index'), route('exam.duties.index', ['trashed' => 1]), route('exam.duties.create'),
            route('exam.duties.show', $duty), route('exam.duties.edit', $duty),
            route('exam.duties.board'), route('exam.duties.board', ['exam_id' => $this->exam->id, 'date' => '2026-12-14', 'start_time' => '09:00', 'end_time' => '12:00']),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_export_formats(): void
    {
        $this->duty();

        $csv = $this->get(route('exam.duties.export', ['format' => 'csv']))->assertOk();
        $this->assertStringContainsString('Ann', $csv->streamedContent());
        $this->get(route('exam.duties.export', ['format' => 'excel']))->assertOk();
        $this->get(route('exam.duties.export', ['format' => 'bogus']))->assertNotFound();
    }

    // ------------------------------------------------------------------ printing

    public function test_the_roster_prints_grouped_by_date_and_as_a_pdf(): void
    {
        $this->duty();
        $this->duty(['teacher_id' => $this->bob->id, 'duty_date' => '2026-12-15']);
        $this->duty(['teacher_id' => $this->bob->id, 'duty_date' => '2026-12-16', 'status' => 'cancelled']);   // not on the roster

        $page = $this->get(route('exam.duties.roster', $this->exam))->assertOk()
            ->assertSee('Mid Term')->assertSee('Ann')->assertSee('Bob')->assertSee('R-101');
        $this->assertSame(2, substr_count($page->getContent(), '<h3 class="day">'));

        $pdf = $this->get(route('exam.duties.roster', ['exam' => $this->exam, 'format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
    }

    public function test_the_duty_slip_lists_one_teachers_duties(): void
    {
        $this->duty();
        $this->duty(['teacher_id' => $this->bob->id, 'classroom_id' => $this->room2->id]);

        $this->get(route('exam.duties.slip', ['teacher' => $this->ann->id, 'exam_id' => $this->exam->id]))
            ->assertOk()->assertSee('Ann')->assertSee('R-101')->assertDontSee('R-102');
        $this->get(route('exam.duties.slip', ['teacher' => $this->ann->id, 'format' => 'pdf']))->assertOk();
    }

    // --------------------------------------------------------------- permissions

    public function test_without_permission_everything_is_forbidden(): void
    {
        $duty = $this->duty();
        $this->actingWith([]);

        $this->get(route('exam.duties.index'))->assertForbidden();
        $this->get(route('exam.duties.board'))->assertForbidden();
        $this->get(route('exam.duties.roster', $this->exam))->assertForbidden();
        $this->get(route('exam.duties.slip', $this->ann))->assertForbidden();
        $this->post(route('exam.duties.store'), $this->payload(['duty_date' => '2026-12-20']))->assertForbidden();
        $this->post(route('exam.duties.board.store'), [])->assertForbidden();
        $this->post(route('exam.duties.mark', $duty), ['status' => 'attended'])->assertForbidden();
        $this->delete(route('exam.duties.destroy', $duty))->assertForbidden();
        $this->post(route('exam.duties.bulk'), ['action' => 'delete', 'ids' => [$duty->id]])->assertForbidden();
    }

    public function test_view_only_cannot_change_anything(): void
    {
        $duty = $this->duty();
        $this->actingWith(['examination.view']);

        $this->get(route('exam.duties.index'))->assertOk();
        $this->get(route('exam.duties.board'))->assertOk();
        $this->post(route('exam.duties.store'), $this->payload(['duty_date' => '2026-12-20']))->assertForbidden();
        $this->post(route('exam.duties.mark', $duty), ['status' => 'attended'])->assertForbidden();
        $this->put(route('exam.duties.update', $duty), $this->payload())->assertForbidden();
        $this->delete(route('exam.duties.destroy', $duty))->assertForbidden();
    }

    public function test_the_year_is_stamped_on_a_duty(): void
    {
        $duty = $this->duty();

        $this->assertSame(AcademicYear::where('is_active', true)->value('id'), $duty->academic_year_id);
    }
}
