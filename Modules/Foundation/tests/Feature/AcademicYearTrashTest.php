<?php

namespace Modules\Foundation\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: academic years. */
class AcademicYearTrashTest extends TestCase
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
        return 'foundation.academic-years';
    }

    /** The seeded active session is always there. */
    protected function baseline(): int
    {
        return 1;
    }

    protected function viewVar(): string
    {
        return 'years';
    }

    protected function model(): string
    {
        return AcademicYear::class;
    }

    protected function make(string $name): Model
    {
        static $n = 0;
        $n++;

        return AcademicYear::create(['title' => $name, 'year' => 2030 + $n, 'start_date' => (2030 + $n).'-01-01', 'end_date' => (2030 + $n).'-12-31', 'is_active' => false]);
    }
}
