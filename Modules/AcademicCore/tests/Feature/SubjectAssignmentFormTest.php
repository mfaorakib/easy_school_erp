<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\StudentGroup;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Modules\AcademicCore\Services\ClassTeacherService;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Tests\TestCase;

/** The subject-assignment screen opens pre-filled; a class teacher slot that was removed can be assigned again; in-use guards. */
class SubjectAssignmentFormTest extends TestCase
{
    use RefreshDatabase;

    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->placement = $this->classAndSection();
    }

    public function test_the_form_opens_with_the_saved_subjects_ticked_and_their_stream_selected(): void
    {
        $maths = Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
        $art = Subject::create(['name' => 'Art', 'type' => 'theory', 'is_active' => true]);
        $science = StudentGroup::create(['name' => 'Science', 'is_active' => true]);
        SubjectAssignment::create($this->placement + ['subject_id' => $maths->id, 'student_group_id' => $science->id]);

        $html = $this->get('/academic/subject-assignments?class_id='.$this->placement['class_id'].'&section_id='.$this->placement['section_id'])
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="subjects\[\]" value="'.$maths->id.'"[^>]*checked/', $html, 'the saved subject is ticked');
        $this->assertDoesNotMatchRegularExpression('/name="subjects\[\]" value="'.$art->id.'"[^>]*checked/', $html, 'an unassigned subject is not');
        $this->assertMatchesRegularExpression('/<option value="'.$science->id.'"\s+selected/', $html, 'the saved stream is selected');
    }

    public function test_saving_again_keeps_the_row_and_unticking_sends_it_to_the_trash(): void
    {
        $maths = Subject::create(['name' => 'Maths', 'type' => 'theory', 'is_active' => true]);
        $art = Subject::create(['name' => 'Art', 'type' => 'theory', 'is_active' => true]);

        $this->post('/academic/subject-assignments', $this->placement + ['subjects' => [$maths->id, $art->id]])->assertSessionHasNoErrors();
        $ids = SubjectAssignment::where($this->placement)->pluck('id')->all();
        $this->assertCount(2, $ids);

        // Same ticks again: nothing is deleted or duplicated, and the Trash stays empty.
        $this->post('/academic/subject-assignments', $this->placement + ['subjects' => [$maths->id, $art->id]]);
        $this->assertEqualsCanonicalizing($ids, SubjectAssignment::where($this->placement)->pluck('id')->all());
        $this->assertSame(0, SubjectAssignment::onlyTrashed()->count());

        // Unticking Art moves only Art to the Trash, where it can be restored.
        $this->post('/academic/subject-assignments', $this->placement + ['subjects' => [$maths->id]]);
        $this->assertSame(1, SubjectAssignment::where($this->placement)->count());
        $trashed = SubjectAssignment::onlyTrashed()->firstOrFail();
        $this->assertSame($art->id, $trashed->subject_id);

        $this->post('/academic/subject-assignments/'.$trashed->id.'/restore')->assertSessionHas('status');
        $this->assertSame(2, SubjectAssignment::where($this->placement)->count());
    }

    public function test_a_removed_class_teacher_slot_can_be_assigned_again_and_a_live_one_cannot_be_duplicated(): void
    {
        $service = app(ClassTeacherService::class);
        $slot = $service->assign($this->placement['class_id'], $this->placement['section_id'], []);

        $this->assertThrows(fn () => $service->assign($this->placement['class_id'], $this->placement['section_id'], []), \RuntimeException::class);

        $service->delete($slot);
        $this->assertSoftDeleted($slot);

        // The (class, section, year) key is unique in the database even for trashed rows: it is brought back, not re-inserted.
        $again = $service->assign($this->placement['class_id'], $this->placement['section_id'], []);
        $this->assertSame($slot->id, $again->id);
        $this->assertNotSoftDeleted($slot);
        $this->assertSame(1, ClassTeacherAssignment::withTrashed()->count());
    }

    public function test_a_section_with_students_cannot_be_deleted_but_an_empty_one_can(): void
    {
        app(StudentAdmissionService::class)->admit(['first_name' => 'Enrolled'] + $this->placement);

        $this->delete('/academic/sections/'.$this->placement['section_id'])->assertSessionHas('error');
        $this->assertNotNull(Section::find($this->placement['section_id']));

        $empty = Section::create(['name' => 'Empty', 'is_active' => true]);
        $this->delete('/academic/sections/'.$empty->id)->assertSessionHas('status');
        $this->assertSoftDeleted($empty);
    }

    public function test_a_class_keeps_its_sections_when_it_goes_to_the_trash_and_comes_back(): void
    {
        $class = SchoolClass::create(['name' => 'Class 9', 'is_active' => true]);
        $section = Section::create(['name' => 'B', 'is_active' => true]);
        $this->post('/academic/classes/'.$class->id, ['_method' => 'PUT', 'name' => 'Class 9', 'sections' => [$section->id]])->assertSessionHasNoErrors();

        $this->delete('/academic/classes/'.$class->id)->assertSessionHas('status');
        $this->assertSoftDeleted($class);

        $this->post('/academic/classes/'.$class->id.'/restore')->assertSessionHas('status');
        $this->assertSame([$section->id], SchoolClass::find($class->id)->sections()->pluck('sections.id')->all());
    }

    public function test_a_trashed_class_cannot_come_back_beside_a_live_class_of_the_same_name(): void
    {
        $old = SchoolClass::create(['name' => 'Class 5', 'is_active' => true]);
        $old->delete();
        SchoolClass::create(['name' => 'Class 5', 'is_active' => true]);

        $this->post('/academic/classes/'.$old->id.'/restore')->assertSessionHas('error');

        $this->assertSoftDeleted($old);
    }

    public function test_a_class_with_students_cannot_be_deleted_even_by_force_from_the_trash(): void
    {
        app(StudentAdmissionService::class)->admit(['first_name' => 'Enrolled'] + $this->placement);

        $this->delete('/academic/classes/'.$this->placement['class_id'])->assertSessionHas('error');

        SchoolClass::whereKey($this->placement['class_id'])->update(['deleted_at' => now()]);
        $this->delete('/academic/classes/'.$this->placement['class_id'].'/force')->assertSessionHas('error');
        $this->assertNotNull(SchoolClass::withTrashed()->find($this->placement['class_id']));
    }
}
