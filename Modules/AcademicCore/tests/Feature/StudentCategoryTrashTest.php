<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\AcademicCore\Models\StudentCategory;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: student categories. */
class StudentCategoryTrashTest extends TestCase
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
        return 'academic.student-categories';
    }

    protected function viewVar(): string
    {
        return 'items';
    }

    protected function model(): string
    {
        return StudentCategory::class;
    }

    protected function make(string $name): Model
    {
        return StudentCategory::create(['name' => $name, 'is_active' => true]);
    }
}
