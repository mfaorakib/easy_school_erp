<?php

namespace Modules\Foundation\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/** AC-1: a session cannot repeat a title, overlap another session's dates, and can now be edited and (safely) deleted. */
class AcademicYearRulesTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $current;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->current = AcademicYear::where('is_active', true)->firstOrFail();
    }

    private function payload(array $over = []): array
    {
        $y = (int) date('Y') + 1;

        return $over + ['title' => "Session {$y}", 'year' => $y, 'start_date' => "{$y}-01-01", 'end_date' => "{$y}-12-31"];
    }

    public function test_a_session_can_be_created_with_free_dates(): void
    {
        $this->post('/foundation/academic-years', $this->payload())->assertSessionHasNoErrors();

        $this->assertSame(2, AcademicYear::count());
    }

    public function test_a_second_session_with_the_same_title_is_refused(): void
    {
        $this->post('/foundation/academic-years', $this->payload(['title' => $this->current->title]))->assertSessionHasErrors('title');
    }

    public function test_a_second_session_for_the_same_year_is_refused(): void
    {
        $this->post('/foundation/academic-years', $this->payload(['year' => $this->current->year]))->assertSessionHasErrors('year');
    }

    public function test_dates_that_overlap_another_session_are_refused(): void
    {
        $y = (int) date('Y');

        $this->post('/foundation/academic-years', $this->payload([
            'title' => 'Overlapping', 'year' => $y + 1, 'start_date' => "{$y}-06-01", 'end_date' => ($y + 1).'-05-31',
        ]))->assertSessionHasErrors('start_date');

        $this->assertSame(1, AcademicYear::count());
    }

    public function test_a_year_far_in_the_future_and_backwards_dates_are_refused(): void
    {
        $this->post('/foundation/academic-years', $this->payload(['year' => 2095, 'title' => 'Far', 'start_date' => '2095-01-01', 'end_date' => '2095-12-31']))
            ->assertSessionHasErrors('year');
        $this->post('/foundation/academic-years', $this->payload(['start_date' => '2031-12-31', 'end_date' => '2031-01-01']))
            ->assertSessionHasErrors('end_date');
    }

    public function test_a_session_can_be_edited_without_clashing_with_itself(): void
    {
        $this->put('/foundation/academic-years/'.$this->current->id, [
            'title' => 'Renamed session', 'year' => $this->current->year,
            'start_date' => $this->current->start_date->toDateString(), 'end_date' => $this->current->end_date->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame('Renamed session', $this->current->fresh()->title);
        $this->assertTrue($this->current->fresh()->is_active, 'editing never changes which session is active');
    }

    public function test_the_active_session_cannot_be_deleted(): void
    {
        $this->delete('/foundation/academic-years/'.$this->current->id)->assertSessionHas('error');

        $this->assertNotSoftDeleted($this->current);
    }

    public function test_a_session_holding_students_cannot_be_deleted_or_force_deleted(): void
    {
        $next = AcademicYear::create(['title' => 'Busy', 'year' => (int) date('Y') + 1, 'start_date' => ((int) date('Y') + 1).'-01-01', 'end_date' => ((int) date('Y') + 1).'-12-31', 'is_active' => false]);
        $this->post('/foundation/academic-years/'.$next->id.'/copy-structure', ['from_year_id' => $this->current->id]);
        // A student enrolled into the next session.
        $placement = $this->classAndSection();
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Early'] + $placement);
        app(\Modules\AcademicCore\Services\EnrollmentService::class)->enroll($student->id, $placement['class_id'], $placement['section_id'], $next->id);

        $this->delete('/foundation/academic-years/'.$next->id)->assertSessionHas('error');
        $this->assertNotSoftDeleted($next);

        AcademicYear::whereKey($next->id)->update(['deleted_at' => now()]);
        $this->delete('/foundation/academic-years/'.$next->id.'/force')->assertSessionHas('error');
        $this->assertNotNull(AcademicYear::withTrashed()->find($next->id));
    }

    public function test_a_trashed_session_cannot_be_restored_over_a_clashing_title(): void
    {
        $gone = AcademicYear::create(['title' => 'Echo', 'year' => 2050, 'start_date' => '2050-01-01', 'end_date' => '2050-12-31', 'is_active' => false]);
        $gone->delete();
        AcademicYear::create(['title' => 'Echo', 'year' => 2051, 'start_date' => '2051-01-01', 'end_date' => '2051-12-31', 'is_active' => false]);

        $this->post('/foundation/academic-years/'.$gone->id.'/restore')->assertSessionHas('error');

        $this->assertSoftDeleted($gone);
    }

    public function test_only_users_who_manage_settings_can_change_sessions(): void
    {
        $this->actingAsRole('teacher');

        $this->post('/foundation/academic-years', $this->payload())->assertForbidden();
        $this->put('/foundation/academic-years/'.$this->current->id, $this->payload())->assertForbidden();
    }
}
