<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\AcademicCore\Models\StudentGroup;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: student groups. */
class StudentGroupTrashTest extends TestCase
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
        return 'academic.student-groups';
    }

    protected function viewVar(): string
    {
        return 'items';
    }

    protected function model(): string
    {
        return StudentGroup::class;
    }

    protected function make(string $name): Model
    {
        return StudentGroup::create(['name' => $name, 'is_active' => true]);
    }
}
