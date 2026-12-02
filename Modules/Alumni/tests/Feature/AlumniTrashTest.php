<?php

namespace Modules\Alumni\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\Alumni\Models\Alumnus;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: alumni. */
class AlumniTrashTest extends TestCase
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
        return 'alumni';
    }

    protected function viewVar(): string
    {
        return 'alumni';
    }

    protected function model(): string
    {
        return Alumnus::class;
    }

    protected function make(string $name): Model
    {
        return Alumnus::create(['name' => $name, 'passing_year' => 2015, 'is_active' => true]);
    }
}
