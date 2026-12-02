<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\AcademicCore\Models\Subject;
use Modules\AcademicCore\Models\SubjectAssignment;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: subject assignments. */
class SubjectAssignmentTrashTest extends TestCase
{
    use RefreshDatabase, TrashLifecycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    protected function routeBase(): string
    {
        return 'academic.subject-assignments';
    }

    protected function viewVar(): string
    {
        return 'existing';
    }

    protected function model(): string
    {
        return SubjectAssignment::class;
    }

    protected function make(string $name): Model
    {
        $subject = Subject::create(['name' => $name, 'type' => 'theory', 'is_active' => true]);

        return SubjectAssignment::create($this->classAndSection() + ['subject_id' => $subject->id]);
    }
}
