<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\AcademicCore\Models\SchoolClass;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: classes. */
class ClassTrashTest extends TestCase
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
        return 'academic.classes';
    }

    protected function viewVar(): string
    {
        return 'classes';
    }

    protected function model(): string
    {
        return SchoolClass::class;
    }

    protected function make(string $name): Model
    {
        return SchoolClass::create(['name' => $name, 'is_active' => true]);
    }
}
