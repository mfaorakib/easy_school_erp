<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Tests\TestCase;

/**
 * Class / section / subject setup forms.
 *
 * Found by typing into the real forms: a class or section with an existing
 * name was accepted a second time, a pass mark of 500 was accepted, and a
 * section capacity of 99999999999 died with a 500 (SQL "out of range") because
 * nothing bounded it.
 */
class AcademicSetupValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_a_second_class_with_the_same_name_is_rejected(): void
    {
        SchoolClass::create(['name' => 'Class 6', 'is_active' => true]);

        $this->post('/academic/classes', ['name' => 'Class 6'])->assertSessionHasErrors('name');

        $this->assertSame(1, SchoolClass::where('name', 'Class 6')->count());
    }

    public function test_editing_a_class_without_renaming_it_still_saves(): void
    {
        $class = SchoolClass::create(['name' => 'Class 6', 'is_active' => true]);

        $this->put("/academic/classes/{$class->id}", ['name' => 'Class 6', 'pass_mark' => 40])
            ->assertSessionHasNoErrors();

        $this->assertEquals(40, $class->fresh()->pass_mark);
    }

    public function test_a_deleted_classs_name_can_be_used_again(): void
    {
        SchoolClass::create(['name' => 'Class 6', 'is_active' => true])->delete();

        $this->post('/academic/classes', ['name' => 'Class 6'])->assertSessionHasNoErrors();
    }

    public function test_class_pass_mark_cannot_exceed_100(): void
    {
        $this->post('/academic/classes', ['name' => 'Class X', 'pass_mark' => 500])->assertSessionHasErrors('pass_mark');
        $this->assertFalse(SchoolClass::where('name', 'Class X')->exists());
    }

    public function test_a_second_section_with_the_same_name_is_rejected(): void
    {
        Section::create(['name' => 'A', 'is_active' => true]);

        $this->post('/academic/sections', ['name' => 'A', 'capacity' => 40])->assertSessionHasErrors('name');

        $this->assertSame(1, Section::where('name', 'A')->count());
    }

    public function test_an_absurd_section_capacity_is_a_validation_error_not_a_500(): void
    {
        $this->post('/academic/sections', ['name' => 'Z', 'capacity' => '99999999999'])
            ->assertSessionHasErrors('capacity')
            ->assertRedirect();
    }

    public function test_a_second_subject_with_the_same_code_is_rejected_but_blank_codes_are_fine(): void
    {
        Subject::create(['name' => 'Maths', 'code' => 'MATH', 'type' => 'theory']);

        $this->post('/academic/subjects', ['name' => 'Maths 2', 'code' => 'MATH', 'type' => 'theory'])
            ->assertSessionHasErrors('code');

        $this->post('/academic/subjects', ['name' => 'Art', 'type' => 'theory'])->assertSessionHasNoErrors();
        $this->post('/academic/subjects', ['name' => 'Music', 'type' => 'theory'])->assertSessionHasNoErrors();
    }

    public function test_subject_pass_mark_cannot_exceed_100(): void
    {
        $this->post('/academic/subjects', ['name' => 'Over', 'type' => 'theory', 'pass_mark' => 150])
            ->assertSessionHasErrors('pass_mark');
    }

    public function test_the_last_subject_of_a_section_can_be_unassigned(): void
    {
        $placement = $this->classAndSection();
        $subject = Subject::create(['name' => 'Religion', 'type' => 'theory']);

        $this->post('/academic/subject-assignments', $placement + ['subjects' => [$subject->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, SubjectAssignment::where($placement)->count());

        // With every box unticked the browser sends no `subjects` key at all.
        $this->post('/academic/subject-assignments', $placement)->assertSessionHasNoErrors();

        $this->assertSame(0, SubjectAssignment::where($placement)->count());
    }

    public function test_clearing_across_all_sections_is_refused_rather_than_silently_doing_nothing(): void
    {
        $classId = $this->classAndSection()['class_id'];

        $this->post('/academic/subject-assignments', ['class_id' => $classId])->assertSessionHasErrors('subjects');
    }
}
