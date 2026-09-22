<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Tests\TestCase;

/**
 * Admission id generation.
 *
 * These exist because admission broke completely in production-like data:
 * the sequence was "count of students + 1", and a count can never exceed the
 * highest number already issued, so the first gap in the series made every
 * subsequent admission recompute an id that was taken and die on the UNIQUE
 * index. Both entry points (walk-in and the public application) were dead and
 * no test noticed.
 */
class StudentAdmissionTest extends TestCase
{
    use RefreshDatabase;

    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->placement = $this->classAndSection();
    }

    /** @param array<string,mixed> $extra */
    private function admit(array $extra): Student
    {
        return app(StudentAdmissionService::class)->admit($extra + $this->placement);
    }

    public function test_it_issues_sequential_ids_for_consecutive_admissions(): void
    {
        $first = $this->admit(['first_name' => 'First']);
        $second = $this->admit(['first_name' => 'Second']);

        $this->assertNotSame($first->unique_id, $second->unique_id);
        $this->assertSame($first->admission_no + 1, $second->admission_no);
    }

    public function test_it_does_not_reissue_an_id_a_gap_left_behind(): void
    {
        // Reproduce the production shape exactly: several students admitted,
        // then one in the MIDDLE removed. The highest number issued is now
        // greater than the number of rows, so "count + 1" points at an id
        // somebody already holds - and keeps pointing at it forever.
        $first = $this->admit(['first_name' => 'A']);
        $second = $this->admit(['first_name' => 'B']);
        $third = $this->admit(['first_name' => 'C']);

        $second->forceDelete();

        $next = $this->admit(['first_name' => 'Next']);

        $this->assertNotSame($third->unique_id, $next->unique_id);
        $this->assertNotSame($first->unique_id, $next->unique_id);
        $this->assertSame(
            1,
            Student::withTrashed()->where('unique_id', $next->unique_id)->count(),
            'admission generated an id that was already taken'
        );
    }

    public function test_it_never_reuses_a_deleted_students_id(): void
    {
        $gone = $this->admit(['first_name' => 'Gone']);
        $takenId = $gone->unique_id;
        $takenNo = $gone->admission_no;
        $gone->delete();

        $fresh = $this->admit(['first_name' => 'Fresh']);

        // A trashed student still holds its id under the unique index, and its
        // printed cards and receipts still name it.
        $this->assertNotSame($takenId, $fresh->unique_id);
        $this->assertNotSame($takenNo, $fresh->admission_no);
    }

    public function test_two_students_can_share_a_guardians_phone_number(): void
    {
        $one = $this->admit(['first_name' => 'Sibling One', 'mobile' => '01700000000']);
        $two = $this->admit(['first_name' => 'Sibling Two', 'mobile' => '01700000000']);

        // Siblings share a number; the second must not collide on users.username.
        $this->assertNotSame($one->user->username, $two->user->username);
    }
}
