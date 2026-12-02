<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\AcademicCore\Models\ClassTeacherAssignment;
use Modules\AcademicCore\Models\SchoolClass;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: class teachers. */
class ClassTeacherTrashTest extends TestCase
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
        return 'academic.class-teachers';
    }

    protected function viewVar(): string
    {
        return 'assignments';
    }

    protected function model(): string
    {
        return ClassTeacherAssignment::class;
    }

    protected function make(string $name): Model
    {
        $class = SchoolClass::create(['name' => $name, 'is_active' => true]);

        return ClassTeacherAssignment::create(['class_id' => $class->id, 'section_id' => $this->classAndSection()['section_id'], 'is_active' => true]);
    }
}
