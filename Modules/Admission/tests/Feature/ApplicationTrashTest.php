<?php

namespace Modules\Admission\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Illuminate\Support\Str;
use Modules\Admission\Models\AdmissionApplication;
use Modules\Foundation\Models\AcademicYear;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: admission applications. */
class ApplicationTrashTest extends TestCase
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
        return 'admission.admin.applications';
    }

    protected function viewVar(): string
    {
        return 'applications';
    }

    protected function model(): string
    {
        return AdmissionApplication::class;
    }

    protected function make(string $name): Model
    {
        return AdmissionApplication::create([
            'reference_no' => 'APP-'.strtoupper(Str::random(8)), 'first_name' => $name, 'status' => 'pending',
            'desired_class_id' => $this->classAndSection()['class_id'], 'academic_year_id' => AcademicYear::current()->id,
        ]);
    }
}
