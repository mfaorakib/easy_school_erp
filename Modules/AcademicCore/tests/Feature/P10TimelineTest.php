<?php

namespace Modules\AcademicCore\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentDocument;
use Modules\AcademicCore\Models\StudentPromotion;
use Modules\AcademicCore\Services\StudentTimelineService;
use Modules\AcademicCore\Support\OptionalSchema;
use Modules\AcademicCore\Tests\Support\P10Fixtures;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Fees\Services\FeeService;
use Modules\Foundation\Models\AcademicYear;
use Modules\Homework\Models\Homework;
use Modules\Homework\Models\HomeworkStudent;
use Modules\Homework\Models\NotebookCheck;
use Modules\Homework\Models\NotebookCheckStudent;
use Modules\Leave\Models\LeaveType;
use Modules\Leave\Models\StudentLeaveApplication;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookIssue;
use Modules\Library\Models\LibraryMember;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** A student's timeline: every source, in order, filtered, permission-aware, and bounded in cost. */
class P10TimelineTest extends TestCase
{
    use P10Fixtures, RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->shareErrors();
        $this->actingAsRole('super-admin');
        OptionalSchema::flush();
        $this->student = $this->child('Timeline Kid');
    }

    protected function tearDown(): void
    {
        OptionalSchema::flush();
        parent::tearDown();
    }

    private function timeline(array $filters = [], ?User $viewer = null)
    {
        return app(StudentTimelineService::class)->events($this->student, $filters, $viewer ?? auth()->user());
    }

    private function kinds(array $filters = [], ?User $viewer = null): array
    {
        return $this->timeline($filters, $viewer)->pluck('kind')->unique()->values()->all();
    }

    /** Puts a row into every source the timeline reads, each on its own day. */
    private function everything(): void
    {
        $s = $this->student;
        $record = $s->liveRecord()->firstOrFail();
        $year = AcademicYear::current();

        // fees: payment (+ refund, + void), waiver, fine (imposed, paid, waived)
        $assignment = $this->assignment(2000, $s);
        $paid = $this->pay($assignment, 500, ['paid_on' => today()->subDays(40)->toDateString()]);
        app(FeeService::class)->refund($paid, 100, 'overcharged');
        $second = $this->pay($assignment, 300, ['paid_on' => today()->subDays(39)->toDateString()]);
        app(FeeService::class)->voidPayment($second, 'duplicate entry');
        app(FeeService::class)->attachDiscount($assignment, $this->discount(['amount_type' => 'fixed', 'amount' => 50]), 'sibling', auth()->user());
        $fine = $this->fine($s, 25);
        $fine->forceFill(['is_collected' => true, 'collected_at' => now()->subDays(30)])->save();

        // academic: a promotion into a second session
        $next = AcademicYear::create(['title' => 'Next Session', 'year' => (int) date('Y') + 1, 'start_date' => (date('Y') + 1).'-01-01', 'end_date' => (date('Y') + 1).'-12-31', 'is_active' => false]);
        StudentPromotion::create([
            'student_id' => $s->id, 'previous_class_id' => $record->class_id, 'current_class_id' => $record->class_id,
            'previous_year_id' => $year->id, 'current_year_id' => $next->id, 'academic_year_id' => $next->id,
            'previous_roll_no' => 1, 'current_roll_no' => 2, 'result_status' => 'P',
        ]);

        // leave
        $type = LeaveType::create(['name' => 'Sick', 'days_allowed' => 5, 'is_active' => true, 'for_students' => true]);
        StudentLeaveApplication::create([
            'student_id' => $s->id, 'leave_type_id' => $type->id, 'from_date' => today()->subDays(20), 'to_date' => today()->subDays(18),
            'days' => 3, 'reason' => 'Fever', 'status' => 'approved',
        ]);

        // behaviour
        $bt = BehaviourType::create(['title' => 'Helped a friend', 'point' => 4, 'is_active' => true]);
        BehaviourRecord::create(['student_id' => $s->id, 'behaviour_type_id' => $bt->id, 'incident_date' => today()->subDays(15)->toDateString(), 'points' => 4, 'comment' => 'Kind']);

        // results
        $this->sitExam($s, 'Mid Term', ['Maths' => 80, 'English' => 70]);

        // documents: an uploaded file, an ID card and a certificate generation
        StudentDocument::create(['student_id' => $s->id, 'title' => 'Birth certificate copy', 'file_path' => 'x/y.pdf']);
        foreach (['id_card', 'certificate'] as $type) {
            DocumentGenerationLog::create(['document_type' => $type, 'template_id' => 1, 'holder_type' => 'student', 'holder_ids' => [$s->id], 'holder_count' => 1, 'generated_by' => auth()->id(), 'generated_at' => now()->subDays(5)]);
        }

        // library
        $member = LibraryMember::create(['user_id' => $s->user_id, 'member_no' => 'M-1', 'type' => 'student', 'joined_on' => today(), 'is_active' => true]);
        $book = Book::create(['title' => 'Treasure Island', 'quantity' => 2, 'available' => 1, 'is_active' => true]);
        BookIssue::create(['book_id' => $book->id, 'library_member_id' => $member->id, 'issue_date' => today()->subDays(12), 'due_date' => today()->subDays(2), 'return_date' => today()->subDays(1), 'is_returned' => true, 'fine' => 10]);

        // homework (handed in late) and a notebook check with a remark
        $subject = \Modules\AcademicCore\Models\Subject::firstOrCreate(['name' => 'Maths'], ['type' => 'theory', 'is_active' => true]);
        $hw = Homework::create(['class_id' => $record->class_id, 'section_id' => $record->section_id, 'subject_id' => $subject->id, 'title' => 'Chapter 3', 'homework_date' => today()->subDays(14), 'submission_date' => today()->subDays(10)]);
        HomeworkStudent::create(['homework_id' => $hw->id, 'student_id' => $s->id, 'is_complete' => true, 'evaluated_on' => today()->subDays(8)]);
        $check = NotebookCheck::create(['check_date' => today()->subDays(7), 'class_id' => $record->class_id, 'section_id' => $record->section_id, 'subject_id' => $subject->id, 'kind' => 'classwork', 'total_students' => 30, 'checked_count' => 10]);
        NotebookCheckStudent::create(['notebook_check_id' => $check->id, 'student_id' => $s->id, 'status' => 'incomplete', 'remark' => 'Missing last two pages']);

        // attendance: a four-day absence streak well in the past
        $this->attend($s, str_repeat('P', 10).'AAAA'.str_repeat('P', 6));

        // care: a sick-bay visit, an open and a confidential meeting, an award
        $now = ['created_at' => now(), 'updated_at' => now()];
        DB::table('student_health_visits')->insert(['student_id' => $s->id, 'visited_on' => today()->subDays(6)->toDateString(), 'complaint' => 'Headache', 'action_taken' => 'Rested', 'sent_home' => true] + $now);
        DB::table('student_meetings')->insert(['student_id' => $s->id, 'meeting_on' => today()->subDays(4)->toDateString(), 'kind' => 'parent_meeting', 'summary' => 'Talked about progress', 'is_confidential' => false] + $now);
        DB::table('student_meetings')->insert(['student_id' => $s->id, 'meeting_on' => today()->subDays(3)->toDateString(), 'kind' => 'counselling', 'summary' => 'PRIVATE counselling notes', 'is_confidential' => true] + $now);
        DB::table('student_activities')->insert(['student_id' => $s->id, 'kind' => 'award', 'title' => 'Science Fair Winner', 'level' => 'district', 'position' => '1st', 'activity_date' => today()->subDays(2)->toDateString()] + $now);
    }

    public function test_every_source_appears_on_the_timeline(): void
    {
        $this->everything();

        $kinds = $this->kinds();

        foreach ([
            'admission', 'promotion',
            'payment', 'refund', 'void', 'waiver', 'fine', 'fine_paid',
            'leave_applied', 'leave_approved', 'behaviour_positive', 'result_pass',
            'document', 'id_card', 'certificate', 'book_issued', 'book_returned',
            'homework_late', 'notebook', 'absent_streak',
            'health_visit', 'meeting', 'award',
        ] as $expected) {
            $this->assertContains($expected, $kinds, "the timeline lacks a '{$expected}' event");
        }

        $types = $this->timeline()->pluck('type')->unique()->all();
        $this->assertEqualsCanonicalizing(array_keys(StudentTimelineService::TYPES), $types, 'every type has at least one event');
    }

    public function test_events_are_newest_first_and_carry_the_normalised_shape(): void
    {
        $this->everything();

        $events = $this->timeline();
        $times = $events->map(fn ($e) => $e['at']->getTimestamp())->all();
        $sorted = $times;
        rsort($sorted);
        $this->assertSame($sorted, $times, 'newest first');

        foreach ($events as $e) {
            foreach (['at', 'type', 'kind', 'icon', 'title', 'detail', 'link', 'year', 'year_label'] as $key) {
                $this->assertArrayHasKey($key, $e);
            }
            $this->assertNotEmpty($e['title']);
            $this->assertNotEmpty($e['icon']);
            $this->assertContains($e['type'], array_keys(StudentTimelineService::TYPES));
        }

        $payment = $events->first(fn ($e) => $e['kind'] === 'payment' && str_contains($e['title'], '500.00'));
        $this->assertNotNull($payment, 'the 500.00 payment');
        $this->assertSame(AcademicYear::current()->id, $payment['year']);
        $this->assertStringContainsString('/fees/payments/', (string) $payment['link']);
        $voided = $events->first(fn ($e) => $e['kind'] === 'payment' && str_contains($e['title'], '300.00'));
        $this->assertNull($voided['link'], 'a voided receipt has nothing to open');
    }

    public function test_filters_narrow_by_type_year_and_date_range(): void
    {
        $this->everything();

        $onlyFees = $this->timeline(['type' => 'fees']);
        $this->assertNotEmpty($onlyFees);
        $this->assertSame(['fees'], $onlyFees->pluck('type')->unique()->all());

        $two = $this->timeline(['type' => ['behaviour', 'leave']]);
        $this->assertEqualsCanonicalizing(['behaviour', 'leave'], $two->pluck('type')->unique()->all());

        $range = $this->timeline(['from' => today()->subDays(16)->toDateString(), 'to' => today()->subDays(14)->toDateString()]);
        $this->assertSame(['behaviour_positive'], $range->pluck('kind')->unique()->all(), 'only the behaviour record of 15 days ago falls in that window');

        $next = AcademicYear::where('title', 'Next Session')->firstOrFail();
        $inNext = $this->timeline(['year' => $next->id]);
        $this->assertSame(['promotion'], $inNext->pluck('kind')->unique()->all(), 'the promotion belongs to the session it moved the student into');

        $this->assertSame($this->timeline()->count(), $this->timeline(['type' => 'nonsense', 'year' => 'abc', 'from' => '31/12/2020', 'to' => 'x'])->count(), 'garbage filters are ignored, never a 500');
    }

    public function test_a_confidential_meeting_is_absent_without_the_confidential_permission_and_present_with_it(): void
    {
        $this->everything();

        $teacher = $this->actingAsRole('teacher');
        $this->assertTrue($teacher->can('studentcare.view'));
        $meetings = $this->timeline(['type' => 'meeting'], $teacher);
        $this->assertCount(1, $meetings, 'only the non-confidential meeting');
        $this->assertStringNotContainsString('PRIVATE', json_encode($meetings->all(), JSON_UNESCAPED_UNICODE));

        Permission::findOrCreate('studentcare.confidential', 'web');
        $counsellor = User::create(['name' => 'Counsellor', 'username' => 'counsellor', 'password' => bcrypt('x'), 'is_active' => true]);
        $counsellor->assignRole('teacher');
        $counsellor->givePermissionTo('studentcare.confidential');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $all = $this->timeline(['type' => 'meeting'], $counsellor->fresh());
        $this->assertCount(2, $all);
        $this->assertStringContainsString('PRIVATE counselling notes', json_encode($all->all(), JSON_UNESCAPED_UNICODE));
    }

    public function test_each_source_follows_the_viewers_permissions(): void
    {
        $this->everything();

        $teacher = $this->actingAsRole('teacher');
        $types = $this->timeline([], $teacher)->pluck('type')->unique()->all();

        $this->assertNotContains('fees', $types, 'a teacher cannot see money');
        $this->assertNotContains('library', $types);
        $this->assertContains('behaviour', $types);
        $this->assertContains('academic', $types);

        auth()->logout();
        $this->assertCount(0, app(StudentTimelineService::class)->events($this->student, [], null), 'no signed-in viewer, nothing');
    }

    public function test_missing_optional_tables_are_skipped_not_fatal(): void
    {
        $this->everything();
        $before = $this->timeline();

        // Pretend the care, notebook and library modules were never installed.
        $hidden = ['student_health_visits', 'student_meetings', 'student_activities', 'notebook_check_students', 'notebook_checks', 'book_issues', 'document_generation_logs'];
        OptionalSchema::flush();
        OptionalSchema::has('students');                       // loads the real listing
        $property = new \ReflectionProperty(OptionalSchema::class, 'tables');
        $property->setValue(null, array_diff_key($property->getValue(), array_flip($hidden)));

        $after = $this->timeline();
        $kinds = $after->pluck('kind')->unique()->all();

        $this->assertNotContains('health_visit', $kinds);
        $this->assertNotContains('meeting', $kinds);
        $this->assertNotContains('award', $kinds);
        $this->assertNotContains('notebook', $kinds);
        $this->assertNotContains('book_issued', $kinds);
        $this->assertNotContains('id_card', $kinds);
        $this->assertContains('payment', $kinds, 'everything else still shows');
        $this->assertLessThan($before->count(), $after->count());

        // ... and the risk flags do not need the meetings table either.
        $this->assertIsArray(app(\Modules\AcademicCore\Services\StudentRiskService::class)->flagsFor($this->student));
    }

    public function test_a_notebook_remark_is_shown_with_its_subject(): void
    {
        $this->everything();

        $note = $this->timeline(['type' => 'homework'])->firstWhere('kind', 'notebook');

        $this->assertStringContainsString('Maths', $note['title']);
        $this->assertSame('Missing last two pages', $note['detail']);
    }

    public function test_the_timeline_page_for_a_student_with_years_of_data_is_bounded_in_queries(): void
    {
        $this->everything();
        // Years of history: lots of rows in the high-volume sources.
        $a = $this->assignment(100, $this->student);
        foreach (range(1, 60) as $i) {
            $this->pay($a, 1, ['paid_on' => today()->subDays($i)->toDateString()]);
        }

        $count = $this->queries(fn () => app(StudentTimelineService::class)->for($this->student, [], 20, auth()->user()));

        $this->assertLessThanOrEqual(28, $count, 'the merge must stay at about twenty queries however much history there is');
    }

    public function test_the_paginator_pages_the_merged_list(): void
    {
        $this->everything();
        $total = $this->timeline()->count();

        $first = app(StudentTimelineService::class)->for($this->student, [], 10, auth()->user());
        $this->assertSame($total, $first->total());
        $this->assertCount(10, $first->items());

        $page2 = $this->get(route('academic.students.timeline', ['student' => $this->student, 'tl_page' => 2]));
        $page2->assertOk();
    }

    public function test_the_timeline_page_partial_filter_form_print_and_pdf_render(): void
    {
        $this->everything();

        $this->get(route('academic.students.timeline', $this->student))
            ->assertOk()->assertSee('Science Fair Winner')->assertSee('Birth certificate copy')->assertSee('tl_type', false);
        $this->get(route('academic.students.timeline', ['student' => $this->student, 'tl_type' => 'fees']))
            ->assertOk()->assertDontSee('Science Fair Winner')->assertSee('Receipt');

        $this->get(route('academic.students.timeline.print', $this->student))
            ->assertOk()->assertSee('Science Fair Winner')->assertSee('Timeline Kid')->assertSee(__('p10.history_sheet'));
        $this->get(route('academic.students.timeline.print', ['student' => $this->student, 'tl_type' => 'leave']))
            ->assertOk()->assertDontSee('Science Fair Winner')->assertSee('Fever', false);

        $pdf = $this->get(route('academic.students.timeline.print', ['student' => $this->student, 'format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $html = view('academiccore::students.profile.partials.timeline', ['student' => $this->student])->render();
        $this->assertStringContainsString('p10-tl-item', $html);
    }

    public function test_the_timeline_and_the_history_sheet_need_students_view(): void
    {
        $this->actingAsRole('driver');

        $this->get(route('academic.students.timeline', $this->student))->assertForbidden();
        $this->get(route('academic.students.timeline.print', $this->student))->assertForbidden();
    }

    public function test_a_student_with_nothing_recorded_gets_the_empty_state(): void
    {
        $this->get(route('academic.students.timeline', ['student' => $this->student, 'tl_type' => 'library']))
            ->assertOk()->assertSee(__('p10.timeline_no_match'));
    }
}
