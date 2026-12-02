<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentDocument;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Tests\TestCase;

/**
 * D-1 (security): a student's documents (birth certificate, transfer certificate ...) used to
 * sit on the PUBLIC disk, so /storage/students/documents/<name> opened for anybody - no login,
 * no permission. They now live on the private disk and are streamed by an authorised route that
 * needs `students.view`.
 */
class StudentDocumentsArePrivateTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private Student $sibling;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        Storage::fake('local');
        Storage::fake('public');

        $admit = app(StudentAdmissionService::class);
        $this->student = $admit->admit(['first_name' => 'Doc Owner', 'guardian_name' => 'Mum', 'guardian_mobile' => '01711000010'] + $this->classAndSection());
        $this->sibling = $admit->admit(['first_name' => 'Someone Else', 'guardian_name' => 'Aunt', 'guardian_mobile' => '01711000020'] + $this->classAndSection());
    }

    private function document(Student $student, string $disk = 'local', string $title = 'Birth certificate'): StudentDocument
    {
        $path = 'students/documents/'.uniqid().'.pdf';
        Storage::disk($disk)->put($path, '%PDF-1.4 birth certificate');

        return StudentDocument::create(['student_id' => $student->id, 'title' => $title, 'file_path' => $path]);
    }

    private function url(StudentDocument $doc): string
    {
        return route('academic.students.documents.file', [$doc->student_id, $doc->id]);
    }

    public function test_an_upload_is_stored_on_the_private_disk_never_the_public_one(): void
    {
        $this->actingAsRole('super-admin');

        $this->post(route('academic.students.documents.store', $this->student->id), [
            'title' => 'Birth certificate',
            'file' => UploadedFile::fake()->createWithContent('cert.pdf', '%PDF-1.4 birth certificate'),
        ])->assertSessionHasNoErrors();

        $doc = StudentDocument::firstOrFail();
        Storage::disk('local')->assertExists($doc->file_path);
        Storage::disk('public')->assertMissing($doc->file_path);
        $this->assertStringContainsString('/documents/'.$doc->id.'/file', $doc->url());

        // Neither the documents tab nor the student page links a /storage URL any more.
        $this->get(route('academic.students.documents.index', $this->student->id))->assertOk()
            ->assertSee($doc->url(), false)->assertDontSee('/storage/students/', false);
        $this->get(route('academic.students.show', ['student' => $this->student, 'tab' => 'documents']))->assertOk()
            ->assertSee($doc->url(), false)->assertDontSee('/storage/students/', false);
    }

    public function test_someone_with_students_view_gets_the_bytes(): void
    {
        $doc = $this->document($this->student);
        $this->actingAsRole('teacher'); // teachers hold students.view

        $response = $this->get($this->url($doc))->assertOk();

        $this->assertSame('%PDF-1.4 birth certificate', $response->streamedContent());
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('Birth certificate.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_a_logged_in_user_without_students_view_is_forbidden(): void
    {
        $doc = $this->document($this->student);

        $this->actingAsRole('librarian'); // holds no students.view
        $this->get($this->url($doc))->assertForbidden();
    }

    public function test_a_student_or_guardian_cannot_use_the_staff_route(): void
    {
        $doc = $this->document($this->student);

        foreach ([$this->student->fresh()->user, $this->student->fresh()->guardian->user] as $family) {
            $this->actingAs($family)->get($this->url($doc))->assertForbidden();
        }
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $doc = $this->document($this->student);

        $this->get($this->url($doc))->assertRedirect('/login');
    }

    public function test_a_document_id_under_the_wrong_student_is_a_404(): void
    {
        $doc = $this->document($this->sibling);
        $this->actingAsRole('super-admin');

        $this->get(route('academic.students.documents.file', [$this->student->id, $doc->id]))->assertNotFound();
        $this->get($this->url($doc))->assertOk();
    }

    public function test_a_file_not_yet_moved_off_the_public_disk_is_still_served(): void
    {
        $doc = $this->document($this->student, 'public');
        $this->actingAsRole('super-admin');

        $this->get($this->url($doc))->assertOk();
    }

    public function test_a_missing_file_is_a_404(): void
    {
        $doc = $this->document($this->student);
        Storage::disk('local')->delete($doc->file_path);
        $this->actingAsRole('super-admin');

        $this->get($this->url($doc))->assertNotFound();
    }

    public function test_deleting_a_document_for_good_removes_the_file_from_both_disks(): void
    {
        $private = $this->document($this->student);
        $legacy = $this->document($this->student, 'public');
        $this->actingAsRole('super-admin');
        $private->delete();
        $legacy->delete();

        $this->delete(route('academic.student-documents.force', $private->id))->assertSessionHas('status');
        $this->delete(route('academic.student-documents.force', $legacy->id))->assertSessionHas('status');

        Storage::disk('local')->assertMissing($private->file_path);
        Storage::disk('public')->assertMissing($legacy->file_path);
    }

    public function test_the_data_migration_moves_public_documents_to_the_private_disk(): void
    {
        $doc = $this->document($this->student, 'public');

        $migration = require base_path('Modules/AcademicCore/database/migrations/2026_12_01_910002_move_student_documents_to_private_disk.php');
        $migration->up();

        Storage::disk('local')->assertExists($doc->file_path);
        Storage::disk('public')->assertMissing($doc->file_path);
        $this->assertSame('%PDF-1.4 birth certificate', Storage::disk('local')->get($doc->file_path));

        $migration->up(); // safe to run again
        Storage::disk('local')->assertExists($doc->file_path);

        $migration->down();
        Storage::disk('public')->assertExists($doc->file_path);
        Storage::disk('local')->assertMissing($doc->file_path);
    }
}
