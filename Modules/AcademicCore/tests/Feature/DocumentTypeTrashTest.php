<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Modules\AcademicCore\Models\DocumentType;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: document types. */
class DocumentTypeTrashTest extends TestCase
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
        return 'academic.document-types';
    }

    protected function viewVar(): string
    {
        return 'documentTypes';
    }

    protected function model(): string
    {
        return DocumentType::class;
    }

    protected function make(string $name): Model
    {
        return DocumentType::create(['name' => $name, 'is_active' => true]);
    }
}
