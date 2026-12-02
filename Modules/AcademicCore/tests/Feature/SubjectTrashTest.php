<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\AcademicCore\Models\Subject;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: subjects. */
class SubjectTrashTest extends TestCase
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
        return 'academic.subjects';
    }

    protected function viewVar(): string
    {
        return 'subjects';
    }

    protected function model(): string
    {
        return Subject::class;
    }

    protected function make(string $name): Model
    {
        return Subject::create(['name' => $name, 'type' => 'theory', 'is_active' => true]);
    }
}
