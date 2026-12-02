<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Modules\AcademicCore\Models\StudentHealthProfile;
use Modules\AcademicCore\Tests\Support\CareFixtures;
use Tests\TestCase;

/** Blade errors are invisible until a page is opened: open every care page, in every language, as a super admin. */
class CareSmokeTest extends TestCase
{
    use CareFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_every_list_create_show_edit_and_overview_page_opens(): void
    {
        $student = $this->admitStudent('Smoke Student');
        StudentHealthProfile::create(['student_id' => $student->id, 'blood_group' => 'O+', 'allergies' => 'Peanuts, Dust']);

        $this->get(route('academic.students.care.index', $student))->assertOk()->assertSee('Peanuts')->assertSee('O+');
        $this->get(route('academic.students.care.health.edit', $student))->assertOk();

        foreach (array_keys($this->careModels()) as $kind) {
            $record = $this->createCare($kind, $student);

            $this->get(route('academic.care.'.$kind.'.index'))->assertOk();
            $this->get(route('academic.care.'.$kind.'.index', ['trashed' => 1]))->assertOk();
            $this->get(route('academic.care.'.$kind.'.index', ['student_id' => $student->id, 'q' => 'a']))->assertOk();
            $this->get(route('academic.students.care.'.$kind.'.create', $student))->assertOk();
            $this->get(route('academic.students.care.'.$kind.'.show', [$student, $record]))->assertOk();
            $this->get(route('academic.students.care.'.$kind.'.edit', [$student, $record]))->assertOk();
            $this->get(route('academic.care.add', $kind))->assertOk();
        }

        foreach (['visits', 'meetings', 'activities', 'contacts'] as $kind) {
            foreach (['csv', 'excel', 'pdf'] as $format) {
                $this->get(route('academic.care.'.$kind.'.export', $format))->assertOk();
            }
        }
    }

    public function test_the_pages_render_in_bangla_and_arabic_too(): void
    {
        $student = $this->admitStudent('Lang Student');
        foreach (array_keys($this->careModels()) as $kind) {
            $this->createCare($kind, $student);
        }

        foreach (['bn', 'ar'] as $locale) {
            App::setLocale($locale);
            $this->get(route('academic.students.care.index', $student))->assertOk();
            $this->get(route('academic.care.meetings.index'))->assertOk();
            $this->get(route('academic.care.activities.index'))->assertOk();
        }
    }

    public function test_the_choose_a_student_step_forwards_to_that_students_form(): void
    {
        $student = $this->admitStudent('Pick Me');

        $this->get(route('academic.care.add', ['kind' => 'visits', 'student_id' => $student->id]))
            ->assertRedirect(route('academic.students.care.visits.create', $student));
        $this->get(route('academic.care.add', 'nonsense'))->assertNotFound();
    }

    public function test_the_four_profile_partials_render_on_their_own(): void
    {
        $student = $this->admitStudent('Partial Student');
        foreach (['visits', 'meetings', 'activities', 'contacts', 'vaccinations', 'measurements', 'pickups'] as $kind) {
            $this->createCare($kind, $student);
        }

        foreach (['health', 'contacts', 'meetings', 'activities'] as $partial) {
            $html = view('academic::students.profile.partials.'.$partial, ['student' => $student])->render();
            $this->assertNotSame('', trim($html), "$partial partial is empty");
        }
    }

    public function test_the_partials_render_nothing_without_the_permission(): void
    {
        $student = $this->admitStudent('Hidden Student');
        $this->createCare('visits', $student);
        $this->createCare('meetings', $student);

        $this->actingAsWith(['students.view'], 'no-care');

        foreach (['health', 'contacts', 'meetings', 'activities'] as $partial) {
            $this->assertSame('', trim(view('academic::students.profile.partials.'.$partial, ['student' => $student])->render()));
        }
    }
}
