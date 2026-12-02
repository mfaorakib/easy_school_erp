<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\AcademicCore\Models\Section;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: sections. */
class SectionTrashTest extends TestCase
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
        return 'academic.sections';
    }

    protected function viewVar(): string
    {
        return 'sections';
    }

    protected function model(): string
    {
        return Section::class;
    }

    protected function make(string $name): Model
    {
        return Section::create(['name' => $name, 'is_active' => true]);
    }
}
