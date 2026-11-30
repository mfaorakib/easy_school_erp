<?php

namespace Modules\Homework\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Subject;
use Tests\TestCase;

/** Homework evaluation marks (decimal 6,2) died with a 500 when typed too large. */
class HomeworkMarksLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** @param array<string,mixed> $over */
    private function payload(array $over = []): array
    {
        return $over + $this->classAndSection() + [
            'subject_id' => Subject::create(['name' => 'Maths', 'code' => 'M1', 'is_active' => true])->id,
            'title' => 'Worksheet', 'homework_date' => date('Y-m-d'), 'submission_date' => date('Y-m-d', strtotime('+3 days')),
        ];
    }

    public function test_oversized_evaluation_marks_are_a_field_error(): void
    {
        $this->post('/homework/homeworks', $this->payload(['evaluation_marks' => 99999999999]))->assertSessionHasErrors('evaluation_marks');
    }

    public function test_normal_marks_save(): void
    {
        $this->post('/homework/homeworks', $this->payload(['evaluation_marks' => 20]))->assertSessionHasNoErrors();
    }
}
