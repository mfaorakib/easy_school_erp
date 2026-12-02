<?php

namespace Modules\GuardianPortal\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Homework\Models\Homework;
use Tests\TestCase;

/**
 * The portal is opened on a phone far more often than on a desk: it has to
 * behave like an app (bottom tabs, safe-area aware, one brand colour) and its
 * lists must be paged rather than dumped whole.
 */
class PortalShellTest extends TestCase
{
    use RefreshDatabase;

    private Student $mine;

    private User $guardian;

    /** @var array{class_id:int,section_id:int} */
    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();

        $this->placement = $this->classAndSection();
        $this->mine = app(StudentAdmissionService::class)->admit(
            ['first_name' => 'Mine', 'guardian_name' => 'Mum', 'guardian_mobile' => '01711000010'] + $this->placement
        );
        $this->guardian = $this->mine->fresh()->guardian->user;
    }

    public function test_the_shell_is_built_for_phones(): void
    {
        $html = $this->actingAs($this->guardian)->get('/portal')->assertOk()->getContent();

        // Edge-to-edge viewport and safe-area padding for notches / home bars.
        $this->assertStringContainsString('viewport-fit=cover', $html);
        $this->assertStringContainsString('env(safe-area-inset-bottom', $html);
        // One brand colour, matching the manifest — the old purple is gone.
        $this->assertStringContainsString('<meta name="theme-color" content="#0d7d5e">', $html);
        $this->assertStringNotContainsString('#4f46e5', $html);
        // Five bottom tabs, the last one opening the "More" sheet.
        $this->assertSame(5, substr_count($html, 'class="tab"'));
        $this->assertStringContainsString('id="moreSheet"', $html);
    }

    public function test_the_dashboard_shows_the_child_and_the_headline_cards(): void
    {
        $this->actingAs($this->guardian)->get('/portal')
            ->assertOk()
            ->assertSee('Mine')
            ->assertSee(__('ui.attendance_rate'))
            ->assertSee(__('ui.gp_fees_due'))
            ->assertSee(__('ui.gp_latest_result'))
            ->assertSee(__('ui.gp_next_exam'))
            ->assertSee("/portal/children/{$this->mine->id}/results", false);
    }

    public function test_a_family_with_two_children_can_switch_between_them(): void
    {
        $sibling = app(StudentAdmissionService::class)->admit(
            ['first_name' => 'Sibling', 'guardian_name' => 'Mum', 'guardian_mobile' => '01711000010'] + $this->placement
        );

        $this->actingAs($this->guardian);

        $this->get('/portal')->assertOk()
            ->assertSee('class="chip"', false)
            ->assertSee("child={$sibling->id}", false);

        // ?child= picks who the cards are about …
        $this->get("/portal?child={$sibling->id}")->assertSee('Sibling');
        // … and a child that is not theirs is ignored, not trusted.
        $stranger = app(StudentAdmissionService::class)->admit(
            ['first_name' => 'Stranger', 'guardian_name' => 'Other', 'guardian_mobile' => '01711000099'] + $this->placement
        );
        $this->get("/portal?child={$stranger->id}")->assertOk()->assertDontSee('Stranger');
    }

    public function test_long_lists_are_paged(): void
    {
        $maths = Subject::create(['name' => 'Maths', 'code' => 'M1', 'is_active' => true]);

        foreach (range(1, 16) as $n) {
            Homework::create([
                'class_id' => $this->placement['class_id'], 'section_id' => $this->placement['section_id'], 'subject_id' => $maths->id,
                'title' => sprintf('HW %02d', $n), 'homework_date' => now()->toDateString(), 'submission_date' => now()->addDays(3)->toDateString(),
            ]);
        }

        $this->actingAs($this->guardian)
            ->get("/portal/children/{$this->mine->id}/homework")
            ->assertOk()
            ->assertSee(__('ui.gp_page_of', ['page' => 1, 'last' => 2]))
            ->assertSee('HW 16')
            ->assertDontSee('HW 01');
    }
}
