<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentDocument;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\AcademicCore\Tests\Support\TrashLifecycle;
use Tests\TestCase;

/** Soft delete -> Trash tab -> restore -> force delete, bulk, pagination, permission denied: a student's documents. */
class StudentDocumentTrashTest extends TestCase
{
    use RefreshDatabase, TrashLifecycle;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->student = app(StudentAdmissionService::class)->admit(['first_name' => 'Doc Owner'] + $this->classAndSection());
    }

    protected function routeBase(): string
    {
        return 'academic.student-documents';
    }

    protected function viewVar(): string
    {
        return 'documents';
    }

    protected function model(): string
    {
        return StudentDocument::class;
    }

    protected function make(string $name): Model
    {
        return StudentDocument::create(['student_id' => $this->student->id, 'title' => $name, 'file_path' => 'students/documents/'.md5($name).'.pdf']);
    }

    protected function indexUrl(array $query = []): string
    {
        return route('academic.students.documents.index', ['student' => $this->student->id] + $query);
    }

    protected function deleteUrl(Model $m): string
    {
        return route('academic.students.documents.destroy', [$this->student->id, $m->getKey()]);
    }
}
