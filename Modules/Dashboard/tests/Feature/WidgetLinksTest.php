<?php

namespace Modules\Dashboard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The dashboard widgets' "View all" links and the recent-activity feed.
 *
 * A teacher's dashboard linked Notices and Events "View all" to the management
 * pages, and an accountant's linked staff attendance, exam results and student
 * profiles; every one of them ended in a 403. A link is now shown only to
 * someone who can open it, and notices/events fall back to the notice board
 * that anyone with `communication.view` may read.
 *
 * The partials are rendered on their own: the full dashboard also carries the
 * sidebar, which links the same pages and would make these assertions vague.
 */
class WidgetLinksTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
    }

    public function test_a_teacher_is_sent_to_the_board_not_the_notice_management_page(): void
    {
        $this->actingAsRole('teacher');

        $this->view('dashboard::partials.notices', ['notices' => collect()])
            ->assertSee(route('communication.board.index'), false)
            ->assertDontSee(route('communication.notices.index'), false);
    }

    public function test_a_teacher_is_sent_to_the_board_not_the_event_management_page(): void
    {
        $this->actingAsRole('teacher');

        $this->view('dashboard::partials.events', ['events' => collect()])
            ->assertSee(route('communication.board.index'), false)
            ->assertDontSee(route('communication.events.index'), false);
    }

    public function test_the_super_admin_still_gets_the_management_pages(): void
    {
        $this->actingAsRole('super-admin');

        $this->view('dashboard::partials.notices', ['notices' => collect()])
            ->assertSee(route('communication.notices.index'), false);
        $this->view('dashboard::partials.events', ['events' => collect()])
            ->assertSee(route('communication.events.index'), false);
    }

    public function test_an_accountant_gets_no_link_to_staff_attendance_or_exam_results(): void
    {
        $this->actingAsRole('accountant');

        $this->view('dashboard::partials.staff-attendance', [
            'staffAttendance' => ['present' => 0, 'late' => 0, 'half' => 0, 'absent' => 0, 'total' => 0],
        ])->assertDontSee(route('attendance.staff.index'), false);

        $this->view('dashboard::partials.exam-results', ['examResults' => ['exam' => null, 'total' => 0]])
            ->assertDontSee(route('exam.results.index'), false);
    }

    public function test_the_super_admin_gets_the_staff_attendance_and_exam_result_links(): void
    {
        $this->actingAsRole('super-admin');

        $this->view('dashboard::partials.staff-attendance', [
            'staffAttendance' => ['present' => 0, 'late' => 0, 'half' => 0, 'absent' => 0, 'total' => 0],
        ])->assertSee(route('attendance.staff.index'), false);

        $this->view('dashboard::partials.exam-results', ['examResults' => ['exam' => null, 'total' => 0]])
            ->assertSee(route('exam.results.index'), false);
    }

    /** @return array<int,array<string,mixed>> */
    private function feed(): array
    {
        return [[
            'icon' => 'fa-solid fa-sack-dollar', 'text' => 'Fee payment 600 - Rahim', 'time' => null,
            'url' => '/academic/students/7', 'can' => 'students.view',
        ]];
    }

    public function test_an_accountant_sees_the_activity_text_but_no_link_to_a_student_they_cannot_open(): void
    {
        $this->actingAsRole('accountant');

        $this->view('dashboard::partials.activity', ['activity' => $this->feed()])
            ->assertSee('Fee payment 600 - Rahim')
            ->assertDontSee('/academic/students/7', false);
    }

    public function test_someone_who_can_open_students_gets_the_activity_link(): void
    {
        $this->actingAsRole('super-admin');

        $this->view('dashboard::partials.activity', ['activity' => $this->feed()])
            ->assertSee('/academic/students/7', false);
    }

    public function test_an_activity_item_with_no_permission_requirement_is_still_linked(): void
    {
        $this->actingAsRole('accountant');

        $this->view('dashboard::partials.activity', ['activity' => [[
            'icon' => 'fa-solid fa-x', 'text' => 'Something', 'time' => null, 'url' => '/somewhere',
        ]]])->assertSee('/somewhere', false);
    }
}
